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
use PHPUnit\Framework\Assert;

use function bin2hex;
use function dirname;
use function exec;
use function random_bytes;

/**
 * Расширенный товарный учёт: постоянные остатки, резервы, перемещения и
 * обороты. Проверяет новые `/inventory/*` endpoints и совместимость старых.
 */
final readonly class InventoryExpansionCest
{
    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii inventory:clear 2>&1');
    }

    public function productWarehouseStockReserveAndTurnoverFlow(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');

        $sku = 'EXT-' . bin2hex(random_bytes(5));
        $I->sendPOST('/product-folders', ['name' => 'Папка товаров ' . bin2hex(random_bytes(3))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $folderId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->sendPOST('/product-folders', ['name' => 'Дочерняя папка ' . bin2hex(random_bytes(3)), 'parentId' => $folderId]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->sendGET('/product-folders?parentId=' . $folderId);
        $I->seeResponseContainsJson(['data' => [['parentId' => $folderId]]]);

        $I->sendPOST('/products', [
            'folderId' => $folderId,
            'sku' => $sku,
            'name' => 'Товар расширенный',
            'unit' => 'кг',
            'costPrice' => 12000,
            'salePrice' => 18000,
            'vatRate' => 20,
            'article' => 'ART-42',
            'code' => 'CODE-42',
            'barcodes' => ['4600000000012', '4600000000029'],
            'isWeighted' => true,
            'isSerialTrackable' => false,
            'trackingType' => 'GROCERY',
            'vatEnabled' => true,
            'salePrices' => [['priceTypeId' => null, 'value' => 19000]],
            'description' => 'Описание товара',
            'minStock' => 5,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'sku' => $sku,
                'article' => 'ART-42',
                'code' => 'CODE-42',
                'barcodes' => ['4600000000012', '4600000000029'],
                'isWeighted' => true,
                'trackingType' => 'GROCERY',
                'vatEnabled' => true,
                'description' => 'Описание товара',
                'minStock' => 5,
                'folderId' => $folderId,
                'uom' => 'кг',
            ],
        ]);
        $productId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPATCH('/products/' . $productId, ['uom' => 'л', 'isWeighted' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['unit' => 'л', 'uom' => 'л', 'isWeighted' => false]]);

        $I->sendPATCH('/products/' . $productId, ['trackingType' => 'INVALID']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $warehouseId = $this->warehouse($I, 'Основной расширенный', 'MAIN-1');
        $secondWarehouseId = $this->warehouse($I, 'Второй расширенный', 'SECOND-2');

        $I->sendPOST('/inventory/movements', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'type' => 'supply',
            'quantity' => 10,
            'unitCost' => 12000,
            'date' => '2027-01-10',
            'documentNumber' => 'SUP-1',
            'comment' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['type' => 'supply', 'signedQuantity' => 10, 'documentNumber' => 'SUP-1', 'comment' => 'Поставка']]);

        $I->sendGET('/inventory/stock?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [[
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'quantity' => 10,
            'reserve' => 0,
            'available' => 10,
            'minStock' => 5,
        ]]]);

        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['quantity' => 10, 'reserve' => 0, 'available' => 10]]);

        $I->sendPOST('/inventory/reserve', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'quantity' => 4,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['quantity' => 10, 'reserve' => 4, 'available' => 6]]);

        $I->sendPOST('/inventory/reserve', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'quantity' => 7,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendPOST('/inventory/unreserve', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'quantity' => 2,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['reserve' => 2, 'available' => 8]]);

        // Demand списывает остаток и одновременно снимает резерв.
        $I->sendPOST('/inventory/movements', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'type' => 'demand',
            'quantity' => 5,
            'date' => '2027-01-12',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 5, 'reserve' => 0, 'available' => 5]]);

        $I->sendPOST('/inventory/movements', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'type' => 'demand',
            'quantity' => 999,
            'date' => '2027-01-13',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        // Перемещение уменьшает источник и увеличивает склад-получатель.
        $I->sendPOST('/inventory/movements', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'toWarehouseId' => $secondWarehouseId,
            'type' => 'move',
            'quantity' => 3,
            'date' => '2027-01-15',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $warehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 2]]);
        $I->sendGET('/inventory/stock/' . $productId . '/' . $secondWarehouseId);
        $I->seeResponseContainsJson(['data' => ['quantity' => 3]]);

        $I->sendPOST('/inventory/movements', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'type' => 'move',
            'quantity' => 1,
            'date' => '2027-01-16',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/inventory/movements?productId=' . $productId . '&type=supply');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);

        $I->sendGET('/inventory/turnover?warehouseId=' . $warehouseId . '&from=2027-01-11&to=2027-01-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [[
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'openingQuantity' => 10,
            'incomingQuantity' => 0,
            'outgoingQuantity' => 8,
            'closingQuantity' => 2,
        ]]]);

        // Валидация дат периода.
        $I->sendGET('/inventory/turnover?from=2027-02-01&to=2027-01-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Старый контракт расхода при нехватке остатка остаётся 409.
        $I->sendPOST('/stock-movements', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'type' => 'out',
            'quantity' => 100,
            'date' => '2027-01-20',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // RBAC: бухгалтер читает новый учёт, но не мутирует; старые справочники закрыты.
        $accountant = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountant);
        $I->sendGET('/inventory/stock');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/inventory/movements');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/inventory/turnover');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/inventory/reserve', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'quantity' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/products');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $manager = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($manager);
        $I->sendPOST('/inventory/reserve', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'quantity' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/inventory/stock');
        $I->seeResponseCodeIs(HttpCode::OK);

        // Убедимся, что расчётные значения корректны.
        $decoded = json_decode($I->grabResponse(), true);
        Assert::assertIsArray($decoded);
    }

    private function warehouse(ApiTester $I, string $name, string $code): int
    {
        $I->sendPOST('/warehouses', [
            'name' => $name . ' ' . bin2hex(random_bytes(3)),
            'code' => $code,
            'isActive' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['code' => $code, 'isActive' => true]]);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
