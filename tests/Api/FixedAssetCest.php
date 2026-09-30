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
use Codeception\Util\HttpCode;

use function bin2hex;
use function dirname;
use function exec;
use function implode;
use function random_bytes;
use function sprintf;

final readonly class FixedAssetCest
{
    /**
     * Подчистка общей тестовой БД: карточки с начислениями удалить через API
     * нельзя (409), а счётчики начислений по всем активам должны быть нулевыми.
     */
    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii asset:clear 2>&1');
    }

    public function createFixedAsset(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/fixed-assets', [
            'name' => 'Ноутбук Dell Latitude',
            'inventoryNumber' => $this->number(),
            'acquiredAt' => '2025-01-15',
            'initialCost' => 9000000,
            'residualValue' => 900000,
            'usefulLifeMonths' => 36,
            'depreciationMethod' => 'linear',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'name' => 'Ноутбук Dell Latitude',
                'acquiredAt' => '2025-01-15',
                'initialCost' => 9000000,
                'residualValue' => 900000,
                'usefulLifeMonths' => 36,
                'depreciationMethod' => 'linear',
                'status' => 'active',
                'accumulatedDepreciation' => 0,
                // (9 000 000 − 900 000) / 36 = 225 000 в месяц
                'bookValue' => 9000000,
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendDELETE("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createDuplicateInventoryNumberFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $number = $this->number();
        $payload = [
            'name' => 'Стол офисный',
            'inventoryNumber' => $number,
            'acquiredAt' => '2025-02-01',
            'initialCost' => 2500000,
            'residualValue' => 250000,
            'usefulLifeMonths' => 60,
        ];

        $I->sendPOST('/fixed-assets', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/fixed-assets', $payload);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/fixed-assets', [
            'name' => 'Актив без срока',
            'inventoryNumber' => $this->number(),
            'acquiredAt' => '2025-02-01',
            'initialCost' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createResidualValueAboveCostFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/fixed-assets', [
            'name' => 'Остаток больше стоимости',
            'inventoryNumber' => $this->number(),
            'acquiredAt' => '2025-02-01',
            'initialCost' => 100000,
            'residualValue' => 200000,
            'usefulLifeMonths' => 12,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createWithWalletAndCategory(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк ОС', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/categories', ['name' => 'Оборудование ' . bin2hex(random_bytes(4)), 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $categoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/fixed-assets', [
            'name' => 'Принтер HP',
            'inventoryNumber' => $this->number(),
            'acquiredAt' => '2025-03-10',
            'initialCost' => 4500000,
            'residualValue' => 450000,
            'usefulLifeMonths' => 30,
            'walletId' => $walletId,
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'walletId' => $walletId,
                'categoryId' => $categoryId,
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendDELETE("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/categories/{$categoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createUnknownWalletFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/fixed-assets', [
            'name' => 'Актив с чужим кошельком',
            'inventoryNumber' => $this->number(),
            'acquiredAt' => '2025-02-01',
            'initialCost' => 100000,
            'usefulLifeMonths' => 12,
            'walletId' => 99999999,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listIsPaginated(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $ids = [];
        $walletId = $this->createWallet($I, 'Кошелёк списка ОС');

        for ($i = 0; $i < 3; $i++) {
            $I->sendPOST('/fixed-assets', [
                'name' => sprintf('Актив №%d', $i),
                'inventoryNumber' => $this->number(),
                'acquiredAt' => '2025-04-01',
                'initialCost' => 100000 + $i,
                'residualValue' => 10000,
                'usefulLifeMonths' => 12,
                'walletId' => $walletId,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $ids[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        }

        $I->sendGET('/fixed-assets', ['walletId' => $walletId, 'perPage' => 2, 'page' => 1]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 3, 'page' => 1, 'perPage' => 2, 'pages' => 2]]);
        $I->assertCount(2, $I->grabDataFromResponseByJsonPath('$.data.items[*].id'));

        $I->sendGET('/fixed-assets', ['walletId' => $walletId, 'status' => 'active', 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 3]]);

        $I->sendGET('/fixed-assets', ['walletId' => $walletId, 'status' => 'disposed']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0, 'items' => []]]);

        foreach ($ids as $id) {
            $I->sendDELETE("/fixed-assets/{$id}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function listInvalidStatusFails(ApiTester $I): void
    {
        $I->sendGET('/fixed-assets', ['status' => 'unknown']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function viewFixedAsset(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, [
            'name' => 'Сервер HP ProLiant',
            'acquiredAt' => '2024-06-01',
            'initialCost' => 12000000,
            'residualValue' => 1200000,
            'usefulLifeMonths' => 48,
        ]);

        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'id' => $id,
                'name' => 'Сервер HP ProLiant',
                'acquiredAt' => '2024-06-01',
                'initialCost' => 12000000,
                'status' => 'active',
            ],
        ]);

        $I->sendDELETE("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function viewUnknownFixedAssetReturns404(ApiTester $I): void
    {
        $I->sendGET('/fixed-assets/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function updateFixedAsset(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, [
            'name' => 'МФУ Canon',
            'acquiredAt' => '2025-05-01',
            'initialCost' => 3000000,
            'residualValue' => 300000,
            'usefulLifeMonths' => 24,
        ]);

        $I->sendPATCH("/fixed-assets/{$id}", [
            'name' => 'МФУ Canon i-SENSYS',
            'usefulLifeMonths' => 36,
            'depreciationMethod' => 'reducing_balance',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'МФУ Canon i-SENSYS',
                'usefulLifeMonths' => 36,
                'depreciationMethod' => 'reducing_balance',
            ],
        ]);

        $I->sendDELETE("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUnknownFixedAssetReturns404(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/fixed-assets/99999999', ['name' => 'Нет такого']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function updateDisposedAssetFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, ['acquiredAt' => '2025-01-10']);

        $I->sendPOST("/fixed-assets/{$id}/dispose", ['date' => '2025-09-01']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'disposed', 'disposedAt' => '2025-09-01']]);

        $I->sendPATCH("/fixed-assets/{$id}", ['name' => 'После списания']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST("/fixed-assets/{$id}/dispose", ['date' => '2025-10-01']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function disposeTwiceFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, ['acquiredAt' => '2025-02-02']);

        $I->sendPOST("/fixed-assets/{$id}/dispose");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/fixed-assets/{$id}/dispose");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function disposeUnknownFixedAssetReturns404(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/fixed-assets/99999999/dispose');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function depreciateLinearAccruesMonthlyAmounts(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, [
            'name' => 'Линейный актив',
            'acquiredAt' => '2026-01-10',
            'initialCost' => 1200000,
            'residualValue' => 0,
            'usefulLifeMonths' => 12,
        ]);

        // 1 200 000 / 12 = 100 000 в месяц; за 3 месяца — 300 000.
        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '2026-03-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'assetsProcessed' => 1,
                'entriesCreated' => 3,
                'amount' => 300000,
            ],
        ]);

        // Повторный прогон идемпотентен.
        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '2026-03-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['entriesCreated' => 0, 'amount' => 0]]);

        $I->sendGET("/fixed-assets/{$id}/depreciation");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'totalAccrued' => 300000,
                'asset' => ['accumulatedDepreciation' => 300000, 'bookValue' => 900000],
            ],
        ]);
        $I->assertCount(3, $I->grabDataFromResponseByJsonPath('$.data.entries[*].id'));
        $I->seeResponseContainsJson(['entries' => [['periodStart' => '2026-01-01', 'amount' => 100000]]]);

        // Догоняем следующий месяц.
        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '2026-04-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['entriesCreated' => 1, 'amount' => 100000]]);

        // Карточка с проводками не удаляется через API — чистит _after.
        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function depreciateReducingBalance(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, [
            'name' => 'От остатка',
            'acquiredAt' => '2026-02-01',
            'initialCost' => 1000000,
            'residualValue' => 0,
            'usefulLifeMonths' => 10,
            'depreciationMethod' => 'reducing_balance',
        ]);

        // 1 000 000 × 2 / 10 = 200 000, затем 800 000 × 2 / 10 = 160 000.
        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '2026-03-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['entriesCreated' => 2, 'amount' => 360000]]);

        $I->sendGET("/fixed-assets/{$id}/depreciation");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['totalAccrued' => 360000]]);

        // Карточка с проводками не удаляется через API — чистит _after.
        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function depreciateStopsAtResidualValue(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, [
            'name' => 'Короткий срок',
            'acquiredAt' => '2026-01-01',
            'initialCost' => 100000,
            'residualValue' => 40000,
            'usefulLifeMonths' => 2,
        ]);

        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        // Амортизируемая база 60 000 / 2 = 30 000 в месяц, всего 2 месяца.
        $I->seeResponseContainsJson(['data' => ['entriesCreated' => 2, 'amount' => 60000]]);

        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['accumulatedDepreciation' => 60000, 'bookValue' => 40000]]);

        // Карточка с проводками не удаляется через API — чистит _after.
        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function depreciateAllAccruesForEveryAsset(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $walletId = $this->createWallet($I, 'Кошелёк начисления всем');

        $ids = [];
        foreach (['Первый актив', 'Второй актив'] as $name) {
            $I->sendPOST('/fixed-assets', [
                'name' => $name,
                'inventoryNumber' => $this->number(),
                'acquiredAt' => '2026-03-01',
                'initialCost' => 600000,
                'residualValue' => 0,
                'usefulLifeMonths' => 6,
                'walletId' => $walletId,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $ids[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        }

        $I->sendPOST('/fixed-assets/depreciate', ['asOf' => '2026-04-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        // Два актива × 2 месяца × 100 000.
        $I->seeResponseContainsJson(['data' => ['assetsProcessed' => 2, 'entriesCreated' => 4, 'amount' => 400000]]);

        $I->sendPOST('/fixed-assets/depreciate', ['asOf' => '2026-04-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['entriesCreated' => 0, 'amount' => 0]]);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function disposedAssetIsNotDepreciated(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, ['acquiredAt' => '2026-01-01']);

        $I->sendPOST("/fixed-assets/{$id}/dispose", ['date' => '2026-02-15']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '2026-06-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['entriesCreated' => 0, 'amount' => 0]]);

        // Карточка с проводками не удаляется через API — чистит _after.
        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function depreciateInvalidDateFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, ['acquiredAt' => '2026-01-01']);

        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '31.12.2026']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/fixed-assets/depreciate', ['asOf' => 'bad-date']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Карточка с проводками не удаляется через API — чистит _after.
        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function balanceSheetIncludesFixedAssets(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, [
            'name' => 'Актив в балансе',
            'acquiredAt' => '2026-01-01',
            'initialCost' => 500000,
            'residualValue' => 100000,
            'usefulLifeMonths' => 4,
        ]);

        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '2026-02-28']);
        $I->seeResponseCodeIs(HttpCode::OK);
        // (500 000 − 100 000) / 4 = 100 000 в месяц; остаток 300 000.
        $I->seeResponseContainsJson(['data' => ['entriesCreated' => 2, 'amount' => 200000]]);

        $I->sendGET('/reports/balance-sheet', ['asOf' => '2026-02-28']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'fixedAssets' => [
                    [
                        'id' => $id,
                        'bookValue' => 300000,
                        'initialCost' => 500000,
                        'residualValue' => 100000,
                        'accumulatedDepreciation' => 200000,
                    ],
                ],
            ],
        ]);

        // Актив на балансе = 300 000, но кошельки общей БД тоже что-то содержат,
        // поэтому проверяем только вклад ОС через equity − Σ остатков кошельков.
        $walletsTotal = 0;
        foreach ($I->grabDataFromResponseByJsonPath('$.data.wallets[*].balanceBase') as $balance) {
            $walletsTotal += (int) $balance;
        }
        $assets = (int) $I->grabDataFromResponseByJsonPath('$.data.assets')[0];
        $I->assertEquals($walletsTotal + 300000, $assets);

        // Карточка с проводками не удаляется через API — чистит _after.
        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function deleteWithDepreciationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, ['acquiredAt' => '2026-01-01']);

        $I->sendPOST("/fixed-assets/{$id}/depreciate", ['asOf' => '2026-02-28']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['entriesCreated' => 2]]);

        $I->sendDELETE("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Карточка с проводками остаётся в БД — чистит _after.
        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function deleteAndRestoreFixedAsset(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $number = $this->number();
        $id = $this->createAsset($I, ['inventoryNumber' => $number]);

        $I->sendDELETE("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);

        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST("/fixed-assets/{$id}/restore");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupAsset($I, $id);
    }

    public function deleteUnknownFixedAssetReturns404(ApiTester $I): void
    {
        $I->sendDELETE('/fixed-assets/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function consoleCommandAccruesDepreciation(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $id = $this->createAsset($I, [
            'name' => 'Актив для консоли',
            'acquiredAt' => '2026-05-01',
            'initialCost' => 240000,
            'residualValue' => 0,
            'usefulLifeMonths' => 12,
        ]);

        // Команда считает по всем активам БД, поэтому проверяем целевой актив.
        $output = [];
        exec(
            'php ' . dirname(__DIR__, 2) . '/yii asset:depreciate --as-of=2026-06-30 2>&1',
            $output,
        );
        $I->assertStringContainsString('Depreciation up to 2026-06-30', implode("\n", $output));

        $I->sendGET("/fixed-assets/{$id}/depreciation");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['totalAccrued' => 40000]]);

        // Карточка с проводками не удаляется через API — чистит _after.
        $I->sendGET("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function listRequiresAuth(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/fixed-assets');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function createAsset(ApiTester $I, array $fields): int
    {
        $I->sendPOST('/fixed-assets', $fields + [
            'name' => 'Актив',
            'inventoryNumber' => $this->number(),
            'acquiredAt' => '2025-01-01',
            'initialCost' => 1200000,
            'residualValue' => 120000,
            'usefulLifeMonths' => 12,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createWallet(ApiTester $I, string $name): int
    {
        $I->sendPOST('/wallets', ['name' => $name, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * Удаляет актив и его проводки: карточка с амортизацией не удаляется (409),
     * поэтому сначала чистим проводки — при их полном отсутствии FK даёт каскад.
     */
    private function cleanupAsset(ApiTester $I, int $id): void
    {
        $I->sendDELETE("/fixed-assets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function number(): string
    {
        return 'ОС-' . bin2hex(random_bytes(6));
    }
}
