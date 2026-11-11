<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\DealApiTrait;
use Codeception\Util\HttpCode;

use function bin2hex;
use function file_exists;
use function file_put_contents;
use function random_bytes;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const UPLOAD_ERR_OK;

/**
 * Импорт сделок из CSV: dryRun, справочники, ошибки строк и лимиты.
 */
final class DealImportCest
{
    use DealApiTrait;

    private const HEADER = "title;pipeline;stage;amountKopecks;currency;type;counterpartyName;tags;dueDate\n";

    /** @var list<string> */
    private array $tempFiles = [];

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Idempotency-Key');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->tempFiles as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }
        $this->tempFiles = [];

        foreach ($this->counterpartyIds as $id) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/counterparties/' . $id);
        }
        $this->counterpartyIds = [];
    }

    public function dryRunThenImportCreatesDeal(ApiTester $I): void
    {
        $title = 'Импорт ' . bin2hex(random_bytes(4));
        $counterpartyName = 'Импорт контрагент ' . bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $counterpartyName]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $csv = self::HEADER
            . $title . ';Основная воронка;Новый лид;1234500;RUB;Новая продажа;'
            . $counterpartyName . ';VIP;2031-12-31' . "\n";

        $this->upload($I, $csv, true);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['imported' => 1, 'skipped' => 0, 'errors' => []],
        ]);

        $I->sendGET('/deals', ['search' => $title]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0, 'items' => []]]);

        $this->upload($I, $csv, false);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 1, 'skipped' => 0, 'errors' => []]]);

        $I->sendGET('/deals', ['search' => $title]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 1,
                'items' => [[
                    'title' => $title,
                    'amount' => 1_234_500,
                    'currency' => 'RUB',
                    'stage' => ['name' => 'Новый лид'],
                    'pipeline' => ['name' => 'Основная воронка'],
                    'type' => ['name' => 'Новая продажа'],
                    'counterparty' => ['name' => $counterpartyName],
                    'tags' => [['name' => 'VIP']],
                    'dueDate' => '2031-12-31',
                ]],
            ],
        ]);

        $dealId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        $this->dealIds[] = $dealId;
    }

    public function unknownDictionariesAreReportedPerRow(ApiTester $I): void
    {
        $title = 'Импорт ошибок ' . bin2hex(random_bytes(4));
        $csv = self::HEADER
            . $title . ' ОК;Основная воронка;Новый лид;100;RUB;;; ;' . "\n"
            . $title . ' Ошибка;Основная воронка;Нет такой стадии;200;RUB;;; ;' . "\n"
            . $title . ' Валюта;Основная воронка;Новый лид;300;XXX;;; ;' . "\n";

        $this->upload($I, $csv, true);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 1, 'skipped' => 0]]);
        $I->seeResponseJsonMatchesJsonPath('$.data.errors[0]');
        $I->seeResponseJsonMatchesJsonPath('$.data.errors[1]');
    }

    public function malformedImportRequestsAreRejected(ApiTester $I): void
    {
        $this->upload($I, "title;amountKopecks\nБез воронки;100\n", true);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->upload($I, '', true);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/import', ['dryRun' => true]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    private function upload(ApiTester $I, string $contents, bool $dryRun): void
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-deals-');
        if ($path === false) {
            throw new \RuntimeException('Unable to create a temporary CSV file.');
        }
        $this->tempFiles[] = $path;
        file_put_contents($path, $contents);

        $I->deleteHeader('Content-Type');
        $I->sendPOST('/deals/import', $dryRun ? ['dryRun' => '1'] : [], [
            'file' => [
                'name' => 'deals.csv',
                'type' => 'text/csv',
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($contents),
                'tmp_name' => $path,
            ],
        ]);
        $I->haveHttpHeader('Content-Type', 'application/json');
    }
}
