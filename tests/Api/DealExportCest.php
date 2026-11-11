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
use PHPUnit\Framework\Assert;

use function bin2hex;
use function random_bytes;

/**
 * Экспорт сделок в CSV/XLSX: фильтры, BOM, заголовки и защита от формул.
 */
final class DealExportCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->counterpartyIds as $id) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/counterparties/' . $id);
        }
        $this->counterpartyIds = [];
    }

    public function exportCsvContainsFilteredDeal(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyName = 'Экспорт контрагент ' . $suffix;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $counterpartyName]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendGET('/deal-types');
        $typeId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        $I->sendGET('/deal-tags');
        $tagId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);

        $title = 'Экспорт ' . $suffix;
        $dealId = $this->createDeal($I, [
            'title' => $title,
            'amount' => 12_345_600,
            'currency' => 'RUB',
            'counterpartyId' => $counterpartyId,
            'typeId' => $typeId,
            'tags' => [$tagId],
            'dueDate' => '2031-12-31',
        ]);
        $this->dealIds[] = $dealId;

        $I->sendGET('/deals/export', ['format' => 'csv', 'search' => $title]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'text/csv; charset=utf-8');
        $disposition = (string) $I->grabHttpHeader('Content-Disposition');
        Assert::assertStringStartsWith('attachment; filename="deals_', $disposition);
        Assert::assertStringEndsWith('.csv"', $disposition);
        $I->seeResponseContains('id;title;counterparty;amountKopecks;currency;stage;pipeline;type;status;responsible;tags;dueDate;createdAt');
        $I->seeResponseContains(
            $title . ';' . $counterpartyName . ';12345600;RUB;Новый лид;Основная воронка;'
            . 'Новая продажа;open;',
        );
        $I->seeResponseContains(';2031-12-31;');
        Assert::assertStringStartsWith("\xEF\xBB\xBF", (string) $I->grabResponse());
    }

    public function exportXlsxReturnsBinaryFile(ApiTester $I): void
    {
        $title = 'XLSX ' . bin2hex(random_bytes(4));
        $dealId = $this->createDeal($I, ['title' => $title]);
        $this->dealIds[] = $dealId;

        $I->deleteHeader('Content-Type');
        $I->sendGET('/deals/export', ['format' => 'xlsx', 'search' => $title]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
        $disposition = (string) $I->grabHttpHeader('Content-Disposition');
        Assert::assertStringStartsWith('attachment; filename="deals_', $disposition);
        Assert::assertStringEndsWith('.xlsx"', $disposition);

        $contents = (string) $I->grabResponse();
        Assert::assertStringStartsWith('PK', $contents);
        Assert::assertGreaterThan(1_000, strlen($contents));
    }

    public function csvFormulaPrefixIsNeutralized(ApiTester $I): void
    {
        $title = '=SUM(1,1) ' . bin2hex(random_bytes(3));
        $dealId = $this->createDeal($I, ['title' => $title]);
        $this->dealIds[] = $dealId;

        $I->sendGET('/deals/export', ['format' => 'csv', 'search' => 'SUM(1,1)']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContains("'=SUM(1,1) ");
    }

    public function invalidExportFormatIsRejected(ApiTester $I): void
    {
        $I->sendGET('/deals/export', ['format' => 'pdf']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/deals/export', ['format' => 'csv', 'status' => 'unknown']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }
}
