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

use function array_search;
use function bin2hex;
use function dirname;
use function exec;
use function random_bytes;

final class ProductDealStockCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        exec('php ' . dirname(__DIR__, 2) . '/yii inventory:clear 2>&1');
    }

    public function productQuantityAndDealWriteOffFlow(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/warehouses', [
            'name' => 'Склад сделок ' . bin2hex(random_bytes(3)),
            'isActive' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $warehouseId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $sku = 'DEAL-STOCK-' . bin2hex(random_bytes(4));
        $I->sendPOST('/products', [
            'sku' => $sku,
            'name' => 'Товар для сделки',
            'unit' => 'шт',
            'costPrice' => 1000,
            'salePrice' => 2000,
            'warehouseId' => $warehouseId,
            'quantity' => 5,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['quantity' => 5, 'availableQuantity' => 5]]);
        $productId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET('/products/' . $productId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 5]]);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 5]]);

        // Редактирование количества из карточки создаёт корректирующее движение.
        $I->sendPATCH('/products/' . $productId, ['warehouseId' => $warehouseId, 'quantity' => 8]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['quantity' => 8]]);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 8]]);

        $pipeline = $this->defaultDealPipeline($I);
        $wonStageName = array_search('won', $pipeline['stageGroups'], true);
        if ($wonStageName === false) {
            $I->fail('Default pipeline has no won stage');
        }
        $wonStageId = $pipeline['stages'][$wonStageName];
        $openStageName = array_search('open', $pipeline['stageGroups'], true);
        if ($openStageName === false) {
            $I->fail('Default pipeline has no open stage');
        }
        $openStageId = $pipeline['stages'][$openStageName];

        $dealId = $this->createDeal($I, ['warehouseId' => $warehouseId]);
        $this->dealIds[] = $dealId;

        // Дробное количество для складского товара запрещено.
        $I->sendPOST('/deals/' . $dealId . '/items', [
            'productId' => $productId,
            'name' => 'Товар для сделки',
            'quantity' => '1.5',
            'price' => 2000,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deals/' . $dealId . '/items', [
            'productId' => $productId,
            'name' => 'Товар для сделки',
            'quantity' => '2',
            'price' => 2000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPATCH('/deals/' . $dealId, ['stageId' => $wonStageId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'won', 'warehouseId' => $warehouseId]]);

        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 6]]);
        $I->sendGET('/inventory/movements?productId=' . $productId . '&type=demand');
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);

        // Смена стадии внутри won не создаёт повторного списания.
        $I->sendPATCH('/deals/' . $dealId, ['title' => 'Обновлённая сделка']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 6]]);

        // Возврат из won возвращает остаток через sales_return.
        $I->sendPATCH('/deals/' . $dealId, ['stageId' => $openStageId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 8]]);
        $I->sendGET('/inventory/movements?productId=' . $productId . '&type=sales_return');
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);

        // Повторная реализация снова списывает остаток.
        $I->sendPATCH('/deals/' . $dealId, ['stageId' => $wonStageId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 6]]);

        // Недостаток остатка откатывает переход в won.
        $badDealId = $this->createDeal($I, [
            'warehouseId' => $warehouseId,
            'stageId' => $openStageId,
        ]);
        $this->dealIds[] = $badDealId;
        $I->sendPOST('/deals/' . $badDealId . '/items', [
            'productId' => $productId,
            'name' => 'Товар для сделки',
            'quantity' => '100',
            'price' => 2000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->sendPATCH('/deals/' . $badDealId, ['stageId' => $wonStageId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/deals/' . $badDealId);
        $I->seeResponseContainsJson(['data' => ['status' => 'open']]);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 6]]);
    }

    public function digitalProductWriteOffDisabledAndFractionalQuantity(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/warehouses', [
            'name' => 'Цифровой склад ' . bin2hex(random_bytes(3)),
            'isActive' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $warehouseId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $sku = 'DIGITAL-' . bin2hex(random_bytes(4));
        $I->sendPOST('/products', [
            'sku' => $sku,
            'name' => 'Цифровой товар',
            'unit' => 'шт',
            'costPrice' => 100,
            'salePrice' => 200,
            'warehouseId' => $warehouseId,
            'quantity' => 5,
            'writeOffStock' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['writeOffStock' => false, 'quantity' => 5]]);
        $productId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPATCH('/products/' . $productId, ['writeOffStock' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['writeOffStock' => false]]);

        $pipeline = $this->defaultDealPipeline($I);
        $wonStageName = array_search('won', $pipeline['stageGroups'], true);
        if ($wonStageName === false) {
            $I->fail('Default pipeline has no won stage');
        }
        $wonStageId = $pipeline['stages'][$wonStageName];
        $openStageName = array_search('open', $pipeline['stageGroups'], true);
        if ($openStageName === false) {
            $I->fail('Default pipeline has no open stage');
        }
        $openStageId = $pipeline['stages'][$openStageName];

        $dealId = $this->createDeal($I, ['warehouseId' => $warehouseId]);
        $this->dealIds[] = $dealId;

        // Для цифрового товара дробное количество допустимо.
        $I->sendPOST('/deals/' . $dealId . '/items', [
            'productId' => $productId,
            'name' => 'Цифровой товар',
            'quantity' => '1.5',
            'price' => 200,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPATCH('/deals/' . $dealId, ['stageId' => $wonStageId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 5]]);
        $I->sendGET('/inventory/movements?productId=' . $productId . '&type=demand');
        $I->seeResponseContainsJson(['data' => ['total' => 0]]);

        $I->sendPATCH('/deals/' . $dealId, ['stageId' => $openStageId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 5]]);
        $I->sendGET('/inventory/movements?productId=' . $productId . '&type=sales_return');
        $I->seeResponseContainsJson(['data' => ['total' => 0]]);
    }
}
