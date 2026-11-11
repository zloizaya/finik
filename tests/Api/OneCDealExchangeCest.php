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
use function htmlspecialchars;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Нативный обмен с 1С: выгрузка сделок/проводок и импорт сделок CommerceML.
 */
final class OneCDealExchangeCest
{
    use DealApiTrait;

    /** @var list<string> */
    private array $titles = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->titles as $title) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendGET('/deals', ['search' => $title, 'perPage' => 200]);
            $data = json_decode($I->grabResponse(), true);
            $items = is_array($data) && is_array($data['data']['items'] ?? null)
                ? $data['data']['items']
                : [];

            foreach ($items as $item) {
                if (is_array($item) && isset($item['id'])) {
                    $this->deleteDeal($I, (int) $item['id']);
                }
            }
        }

        $this->titles = [];
    }

    public function exportDealsAndAccounting(ApiTester $I): void
    {
        $I->sendGET('/1c/export/deals', ['from' => '2025-01-01', 'to' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/xml; charset=utf-8');

        $dealsXml = $I->grabResponse();
        Assert::assertStringContainsString('<CommerceML', $dealsXml);
        Assert::assertStringContainsString('<Сделки>', $dealsXml);
        Assert::assertStringContainsString('<Сделка>', $dealsXml);

        $I->sendGET('/1c/export/deals', [
            'from' => '2025-01-01',
            'to' => '2026-12-31',
            'status' => 'won',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertStringContainsString('<Статус><![CDATA[won]]></Статус>', $I->grabResponse());

        $I->sendGET('/1c/export/accounting', ['from' => '2025-01-01', 'to' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/xml; charset=utf-8');

        $accountingXml = $I->grabResponse();
        Assert::assertStringContainsString('<CommerceML', $accountingXml);
        Assert::assertStringContainsString('<Проводки>', $accountingXml);

        $I->sendGET('/1c/export/deals', ['from' => '2030-01-01', 'to' => '2025-01-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/1c/export/deals', ['to' => '2030-01-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/1c/export/deals', [
            'from' => '2025-01-01',
            'to' => '2026-12-31',
            'status' => 'unknown',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function importDealsIsIdempotentAndSupportsDryRun(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $externalId = 'onec-' . $suffix;
        $title = 'Сделка из 1С ' . $suffix;

        $xml = $this->dealsXml($externalId, $title);
        $this->sendXml($I, '/1c/import/deals', $xml);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 1, 'updated' => 0, 'skipped' => 0, 'errors' => []]]);

        $this->sendXml($I, '/1c/import/deals', $xml);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 0, 'updated' => 1, 'skipped' => 0]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals', ['search' => $title, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 1,
                'items' => [['title' => $title, 'externalId' => $externalId, 'amount' => 150_000]],
            ],
        ]);
        $this->titles[] = $title;

        // dryRun не пишет сделку.
        $dryTitle = $title . ' dry';
        $dryXml = $this->dealsXml('onec-dry-' . $suffix, $dryTitle);
        $this->sendXml($I, '/1c/import/deals?dryRun=1', $dryXml);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 1]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals', ['search' => $dryTitle, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0]]);

        // JSON-обёртка работает так же, как raw XML.
        $jsonTitle = $title . ' json';
        $I->sendPOST('/1c/import/deals', [
            'document' => $this->dealsXml('onec-json-' . $suffix, $jsonTitle),
            'dryRun' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 1]]);

        $I->sendGET('/deals', ['search' => $jsonTitle, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0]]);
    }

    public function importReportsUnknownCurrency(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $title = 'Сделка с неизвестной валютой ' . $suffix;
        $xml = $this->dealsXml('onec-bad-' . $suffix, $title, currency: 'QQQ');

        $this->sendXml($I, '/1c/import/deals', $xml);
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = json_decode($I->grabResponse(), true);
        $result = is_array($data) && is_array($data['data'] ?? null) ? $data['data'] : [];
        $I->assertSame(0, $result['imported'] ?? -1);
        $I->assertNotEmpty($result['errors'] ?? []);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals', ['search' => $title, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0]]);
    }

    public function importCreatesMissingDictionariesWhenRequested(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $title = 'Сделка с автосозданной валютой ' . $suffix;
        $xml = $this->dealsXml('onec-create-' . $suffix, $title, currency: 'ZZZ');

        $this->sendXml($I, '/1c/import/deals?createMissingDictionaries=1', $xml);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 1, 'errors' => []]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals', ['search' => $title, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);
        $this->titles[] = $title;

        $I->sendGET('/currency/codes');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['code' => 'ZZZ', 'minorUnits' => 2]]]);
    }

    public function rolesAndAuthentication(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/1c/export/deals', ['from' => '2025-01-01', 'to' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/1c/export/accounting', ['from' => '2025-01-01', 'to' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $xml = $this->dealsXml('onec-manager-' . bin2hex(random_bytes(4)), 'Недоступный импорт');
        $this->sendXml($I, '/1c/import/deals', $xml);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/1c/export/deals', ['from' => '2025-01-01', 'to' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/1c/export/accounting', ['from' => '2025-01-01', 'to' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->sendXml($I, '/1c/import/deals', $xml);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated('invalid-token');
        $I->sendGET('/1c/export/deals', ['from' => '2025-01-01', 'to' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    private function sendXml(ApiTester $I, string $url, string $document): void
    {
        $I->haveHttpHeader('Content-Type', 'application/xml');
        $I->sendPOST($url, $document);
        $I->deleteHeader('Content-Type');
    }

    private function dealsXml(
        string $externalId,
        string $title,
        string $currency = 'RUB',
        string $pipeline = 'Основная воронка',
        string $stage = 'Новый лид',
    ): string {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<CommerceML>'
            . '<Сделки><Сделка>'
            . '<Ид>' . htmlspecialchars($externalId, ENT_XML1) . '</Ид>'
            . '<Наименование>' . htmlspecialchars($title, ENT_XML1) . '</Наименование>'
            . '<Сумма>150000</Сумма>'
            . '<Валюта>' . htmlspecialchars($currency, ENT_XML1) . '</Валюта>'
            . '<Воронка>' . htmlspecialchars($pipeline, ENT_XML1) . '</Воронка>'
            . '<Стадия>' . htmlspecialchars($stage, ENT_XML1) . '</Стадия>'
            . '<Статус>open</Статус>'
            . '</Сделка></Сделки>'
            . '</CommerceML>';
    }
}
