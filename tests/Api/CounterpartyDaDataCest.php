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
use App\Tests\Support\Helper\DaDataStub;
use Codeception\Util\HttpCode;

use function bin2hex;
use function dirname;
use function exec;
use function random_bytes;
use function substr;

/**
 * Интеграционные тесты DaData-обогащения, дедупликации, слияния и сверки.
 */
final readonly class CounterpartyDaDataCest
{
    private const INN = '7701234567';

    public function _before(ApiTester $I): void
    {
        DaDataStub::clear();
        DaDataStub::configure([
            'suggestions' => [
                [
                    'query' => self::INN,
                    'name' => 'ООО «Ромашка»',
                    'inn' => self::INN,
                    'kpp' => '770101001',
                    'ogrn' => '1027700132195',
                    'okved' => '62.01',
                    'legalAddress' => 'г. Москва, ул. Тверская, д. 1',
                    'actualAddress' => 'г. Москва, ул. Тверская, д. 1',
                    'directorName' => 'Иванов Иван Иванович',
                    'status' => 'ACTIVE',
                ],
            ],
            'clean' => [
                'address' => ['ул. ленина' => 'г. Москва, ул. Ленина, д. 5'],
                'name' => ['ооо ромашка' => 'ООО «Ромашка»'],
                'phone' => ['+7 999 123-45-67' => '+79991234567'],
                'email' => ['TEST@EXAMPLE.COM' => 'test@example.com'],
            ],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/dadata', [
            'enabled' => true,
            'api_key' => 'test-api-key',
            'secret' => 'test-secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function _after(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/dadata', ['enabled' => false]);
        DaDataStub::clear();
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function settingsApiKeyAloneIsConfiguredAndPartialPatchPreservesSecret(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/dadata', ['api_key' => 'new-api-key']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'configured' => true,
                'apiKeyConfigured' => true,
                'secretConfigured' => true,
            ],
        ]);

        $I->sendPATCH('/settings/dadata', ['secret' => '']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'configured' => true,
                'apiKeyConfigured' => true,
                'secretConfigured' => false,
            ],
        ]);

        $I->sendPATCH('/settings/dadata', ['secret' => 'test-secret']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'configured' => true,
                'apiKeyConfigured' => true,
                'secretConfigured' => true,
            ],
        ]);
    }

    public function enrichFillsEmptyRequisites(ApiTester $I): void
    {
        $id = $this->createCounterparty($I, ['inn' => self::INN]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/counterparties/{$id}/enrich", ['force' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'enriched' => true,
            ],
        ]);

        $I->sendGET("/counterparties/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'kpp' => '770101001',
                'ogrn' => '1027700132195',
                'okved' => '62.01',
                'legalAddress' => 'г. Москва, ул. Тверская, д. 1',
                'directorName' => 'Иванов Иван Иванович',
                'status' => 'active',
            ],
        ]);
        $I->assertNotNull($I->grabDataFromResponseByJsonPath('$.data.dadataSyncedAt')[0] ?? null);
    }

    public function enrichWithoutInnFails(ApiTester $I): void
    {
        $id = $this->createCounterparty($I, ['inn' => null]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/counterparties/{$id}/enrich");
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_message' => 'INN is required for enrichment.']);
    }

    public function enrichFreshDataIsSkipped(ApiTester $I): void
    {
        $id = $this->createCounterparty($I, ['inn' => self::INN]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/counterparties/{$id}/enrich", ['force' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/counterparties/{$id}/enrich");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'enriched' => false,
                'reason' => 'fresh',
            ],
        ]);
    }

    public function enrichDoesNotOverwriteBankDetailsOrSyncedAt(ApiTester $I): void
    {
        $id = $this->createCounterparty($I, [
            'inn' => self::INN,
            'kpp' => '770101001',
            'accountNumber' => '40702810100000000099',
            'bankName' => 'ПАО Банк',
        ]);

        $I->sendGET("/counterparties/{$id}");
        $syncedAt = $I->grabDataFromResponseByJsonPath('$.data.syncedAt')[0] ?? null;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/counterparties/{$id}/enrich", ['force' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/counterparties/{$id}");
        $I->seeResponseContainsJson([
            'data' => [
                'kpp' => '770101001',
                'accountNumber' => '40702810100000000099',
                'bankName' => 'ПАО Банк',
                'syncedAt' => $syncedAt,
            ],
        ]);
    }

    public function disabledIntegrationReturnsServiceUnavailable(ApiTester $I): void
    {
        $id = $this->createCounterparty($I, ['inn' => self::INN]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/dadata', ['enabled' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/counterparties/{$id}/enrich", ['force' => true]);
        $I->seeResponseCodeIs(HttpCode::SERVICE_UNAVAILABLE);
        $I->seeResponseContainsJson(['error_message' => 'DaData integration is disabled.']);
    }

    public function deduplicateFindsGroups(ApiTester $I): void
    {
        $first = $this->createCounterparty($I, ['inn' => self::INN]);
        $second = $this->createCounterparty($I, ['inn' => self::INN]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties/deduplicate');
        $I->seeResponseCodeIs(HttpCode::OK);

        $groups = $I->grabDataFromResponseByJsonPath('$.data.groups')[0] ?? [];
        $I->assertIsArray($groups);
        $found = false;
        foreach ($groups as $group) {
            $ids = [];
            foreach ($group['counterparties'] ?? [] as $item) {
                $ids[] = (int) ($item['id'] ?? 0);
            }
            if (in_array($first, $ids, true) && in_array($second, $ids, true)) {
                $found = true;
            }
        }
        $I->assertTrue($found, 'Expected a duplicate group with both counterparties.');
    }

    public function mergeMovesAndHidesMergedCounterparty(ApiTester $I): void
    {
        $canonical = $this->createCounterparty($I, ['inn' => self::INN]);
        $merged = $this->createCounterparty($I, ['inn' => self::INN, 'name' => 'ООО Дубль']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties/merge', [
            'canonical_id' => $canonical,
            'merged_id' => $merged,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'canonicalId' => $canonical,
                'mergedId' => $merged,
            ],
        ]);

        $I->sendGET("/counterparties/{$merged}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST("/counterparties/{$merged}/restore");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error_message' => 'Cannot restore merged counterparty.']);
    }

    public function deleteAndRestoreRules(ApiTester $I): void
    {
        $id = $this->createCounterparty($I, []);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE("/counterparties/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/counterparties/{$id}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST("/counterparties/{$id}/restore");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id]]);
    }

    public function dadataCleanReturnsNormalizedValue(ApiTester $I): void
    {
        $id = $this->createCounterparty($I, []);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/counterparties/{$id}/dadata/clean", [
            'field' => 'address',
            'value' => 'ул. ленина',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'field' => 'address',
                'source' => 'ул. ленина',
                'value' => 'г. Москва, ул. Ленина, д. 5',
            ],
        ]);
    }

    public function reconciliationStatementReturnsJson(ApiTester $I): void
    {
        $id = $this->createCounterparty($I, []);

        $I->sendGET("/counterparties/{$id}/reconciliation-statement?from=2026-01-01&to=2026-12-31");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'counterparty' => ['id' => $id],
                'period' => ['from' => '2026-01-01', 'to' => '2026-12-31'],
                'openingBalance' => 0,
                'closingBalance' => 0,
                'rows' => [],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createCounterparty(ApiTester $I, array $overrides): int
    {
        $suffix = bin2hex(random_bytes(4));
        $payload = [
            'name' => 'ООО Тест-' . $suffix,
            'inn' => '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
        ];

        foreach ($overrides as $key => $value) {
            if ($value === null) {
                unset($payload[$key]);
                continue;
            }
            $payload[$key] = $value;
        }

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }
}
