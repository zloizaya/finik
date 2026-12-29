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

use function array_filter;
use function array_merge;
use function array_values;
use function bin2hex;
use function dirname;
use function exec;
use function json_decode;
use function random_bytes;
use function urlencode;

/**
 * K3: товары, склады, складские движения, остатки и оценка запасов.
 *
 * SKU и названия складов уникальны на прогон: тесты делят общую БД с остальными
 * цестами, сироты от упавших прогонов чистятся через `yii inventory:clear`
 * в `_after`.
 */
final readonly class InventoryCest
{
    public function _after(ApiTester $I): void
    {
        // Товар со движениями через API не удалить (409), а остатки и оценка
        // считаются по всей таблице — чистим общую тестовую БД целиком.
        exec('php ' . dirname(__DIR__, 2) . '/yii inventory:clear 2>&1');
    }

    // ---------------------------------------------------------------- Товары

    public function createProduct(ApiTester $I): void
    {
        $sku = $this->uniqueSku();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', [
            'sku' => $sku,
            'name' => 'Болт М8',
            'unit' => 'шт',
            'costPrice' => 45000,
            'salePrice' => 90000,
            'vatRate' => 20,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'sku' => $sku,
                'name' => 'Болт М8',
                'unit' => 'шт',
                'costPrice' => 45000,
                'salePrice' => 90000,
                'vatRate' => 20,
                'isActive' => true,
            ],
        ]);
    }

    public function createProductDefaultValues(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', ['sku' => $this->uniqueSku(), 'name' => 'Гайка М8']);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => ['unit' => 'шт', 'costPrice' => 0, 'salePrice' => 0, 'vatRate' => null],
        ]);
    }

    public function createProductInactive(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', [
            'sku' => $this->uniqueSku(),
            'name' => 'Снятый с учёта',
            'isActive' => false,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['isActive' => false]]);
    }

    public function createProductDuplicateSkuFails(ApiTester $I): void
    {
        $sku = $this->uniqueSku();
        $this->makeProduct($I, $sku);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', ['sku' => $sku, 'name' => 'Дубль']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createProductDuplicateSkuWithSpacesFails(ApiTester $I): void
    {
        // Сущность нормализует SKU через trim(), проверка уникальности обязана
        // смотреть на нормализованное значение — иначе падение на индексе (500).
        $sku = $this->uniqueSku();
        $this->makeProduct($I, $sku);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', ['sku' => '  ' . $sku . ' ', 'name' => 'С пробелами']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function createProductValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', ['sku' => '', 'name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/products', ['name' => 'Без SKU']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/products', ['sku' => $this->uniqueSku(), 'name' => 'Товар', 'vatRate' => 150]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/products', ['sku' => $this->uniqueSku(), 'name' => 'Товар', 'costPrice' => -1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listProductsIsPaginated(ApiTester $I): void
    {
        $I->sendGET('/products?perPage=2&page=1');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = $this->data($I);
        Assert::assertIsArray($data);
        Assert::assertArrayHasKey('items', $data);
        Assert::assertArrayHasKey('total', $data);
        Assert::assertArrayHasKey('perPage', $data);
        Assert::assertSame(2, $data['perPage']);
        Assert::assertLessThanOrEqual(2, count($data['items']));
    }

    public function listProductsFiltersBySearch(ApiTester $I): void
    {
        $marker = 'Поиск' . bin2hex(random_bytes(3));
        $this->makeProduct($I, $this->uniqueSku(), ['name' => $marker]);

        $I->sendGET('/products?search=' . urlencode($marker));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['name' => $marker]]]]);

        $I->sendGET('/products?search=' . urlencode('нетакого'));
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(0, $this->data($I)['total']);
    }

    public function viewProductReturnsDetail(ApiTester $I): void
    {
        $id = $this->makeProduct($I, $this->uniqueSku());

        $I->sendGET('/products/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);
    }

    public function viewUnknownProductReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/products/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function updateProduct(ApiTester $I): void
    {
        $id = $this->makeProduct($I, $this->uniqueSku(), ['costPrice' => 1000, 'salePrice' => 2000]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $id, [
            'name' => 'Болт М10',
            'costPrice' => 3000,
            'salePrice' => 5000,
            'isActive' => false,
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['name' => 'Болт М10', 'costPrice' => 3000, 'salePrice' => 5000, 'isActive' => false],
        ]);
    }

    public function updateProductClearsVatRate(ApiTester $I): void
    {
        // null в vatRate — снять НДС, отсутствие поля — не трогать. Различать
        // можно только по array_key_exists, isset() на null даёт false.
        $id = $this->makeProduct($I, $this->uniqueSku(), ['vatRate' => 20]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $id, ['vatRate' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['vatRate' => null]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $id, ['vatRate' => 22]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['vatRate' => 22]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $id, ['name' => 'Без ставки']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['vatRate' => 22, 'name' => 'Без ставки']]);
    }

    public function updateProductDuplicateSkuFails(ApiTester $I): void
    {
        $first = $this->uniqueSku();
        $second = $this->uniqueSku();
        $this->makeProduct($I, $first);
        $secondId = $this->makeProduct($I, $second);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $secondId, ['sku' => $first]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Тот же SKU у себя — не конфликт.
        $I->sendPATCH('/products/' . $secondId, ['sku' => $second]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateProductWithoutFieldsFails(ApiTester $I): void
    {
        $id = $this->makeProduct($I, $this->uniqueSku());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $id, []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function updateUnknownProductReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/99999999', ['name' => 'Нет']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteProduct(ApiTester $I): void
    {
        $id = $this->makeProduct($I, $this->uniqueSku());

        $I->sendDELETE('/products/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/products/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteProductWithMovementsFails(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I);
        $this->receive($I, $productId, $warehouseId, 5, 1000);

        $I->sendDELETE('/products/' . $productId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function deleteUnknownProductReturnsNotFound(ApiTester $I): void
    {
        $I->sendDELETE('/products/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    // ---------------------------------------------------------------- Склады

    public function createWarehouse(ApiTester $I): void
    {
        $name = $this->uniqueWarehouseName();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/warehouses', ['name' => $name, 'address' => 'Москва, Складская 1']);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['name' => $name, 'address' => 'Москва, Складская 1'],
        ]);
    }

    public function createWarehouseDuplicateNameFails(ApiTester $I): void
    {
        $name = $this->uniqueWarehouseName();
        $this->makeWarehouse($I, $name);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/warehouses', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function createWarehouseValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/warehouses', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listWarehousesIsPaginated(ApiTester $I): void
    {
        $I->sendGET('/warehouses?perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = $this->data($I);
        Assert::assertIsArray($data);
        Assert::assertArrayHasKey('items', $data);
        Assert::assertSame(1, $data['perPage']);
    }

    public function viewAndUpdateWarehouse(ApiTester $I): void
    {
        $name = $this->uniqueWarehouseName();
        $id = $this->makeWarehouse($I, $name, 'Адрес 1');

        $I->sendGET('/warehouses/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => $name, 'address' => 'Адрес 1']]);

        // Пустая строка в address — очистить адрес.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/warehouses/' . $id, ['name' => $name . ' (обновлён)', 'address' => '']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => $name . ' (обновлён)', 'address' => null]]);
    }

    public function updateWarehouseDuplicateNameFails(ApiTester $I): void
    {
        $first = $this->uniqueWarehouseName();
        $second = $this->uniqueWarehouseName();
        $this->makeWarehouse($I, $first);
        $secondId = $this->makeWarehouse($I, $second);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/warehouses/' . $secondId, ['name' => $first]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function updateWarehouseWithoutFieldsFails(ApiTester $I): void
    {
        $id = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/warehouses/' . $id, []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function updateUnknownWarehouseReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/warehouses/99999999', ['name' => 'Нет']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteWarehouse(ApiTester $I): void
    {
        $id = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $I->sendDELETE('/warehouses/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/warehouses/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteWarehouseWithMovementsFails(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $this->receive($I, $productId, $warehouseId, 3, 1000);

        $I->sendDELETE('/warehouses/' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function deleteUnknownWarehouseReturnsNotFound(ApiTester $I): void
    {
        $I->sendDELETE('/warehouses/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    // -------------------------------------------------------------- Остатки

    public function balancesComputeFromMovements(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $this->receive($I, $productId, $warehouseId, 10, 45000, '2026-03-01');
        $this->issue($I, $productId, $warehouseId, 4, '2026-03-05');

        $I->sendGET('/stock/balances?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [['productId' => (int) $productId, 'warehouseId' => (int) $warehouseId, 'quantity' => 6]],
        ]);
    }

    public function balancesRespectAsOfDate(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $this->receive($I, $productId, $warehouseId, 10, 45000, '2026-04-01');
        $this->issue($I, $productId, $warehouseId, 3, '2026-04-10');

        $I->sendGET('/stock/balances?warehouseId=' . $warehouseId . '&asOf=2026-04-05');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['quantity' => 10]]]);

        $I->sendGET('/stock/balances?warehouseId=' . $warehouseId . '&asOf=2026-04-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['quantity' => 7]]]);
    }

    public function balancesSeparateWarehouses(ApiTester $I): void
    {
        // Одна номенклатура на двух складах — две строки с разными остатками.
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $first = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $second = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $this->receive($I, $productId, $first, 10, 45000);
        $this->receive($I, $productId, $second, 4, 45000);

        $I->sendGET('/stock/balances');
        $I->seeResponseCodeIs(HttpCode::OK);

        $rows = array_values(array_filter(
            $this->data($I),
            static fn (array $row): bool => (int) $row['productId'] === (int) $productId,
        ));
        Assert::assertCount(2, $rows);
    }

    public function balancesForUnknownWarehouseReturnNotFound(ApiTester $I): void
    {
        $I->sendGET('/stock/balances?warehouseId=99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function balancesValidationFails(ApiTester $I): void
    {
        $I->sendGET('/stock/balances?asOf=не дата');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/stock/balances?warehouseId=0');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    // ------------------------------------------------------------ Движения

    public function movementForUnknownProductReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => 99999999,
            'warehouseId' => 1,
            'type' => 'in',
            'quantity' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function movementForUnknownWarehouseReturnsNotFound(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => 99999999,
            'type' => 'in',
            'quantity' => 1,
            'unitCost' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function issueMoreThanBalanceFails(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $this->receive($I, $productId, $warehouseId, 5, 1000);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'out',
            'quantity' => 6,
            'date' => '2026-05-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function issueBackdatedBeyondBalanceFails(ApiTester $I): void
    {
        // Приход 10-го числа, расход 1-го: на дату расхода остатка не было.
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $this->receive($I, $productId, $warehouseId, 5, 1000, '2026-06-10');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'out',
            'quantity' => 5,
            'date' => '2026-06-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function receiveWithoutCostAndWithoutProductCostFails(ApiTester $I): void
    {
        // Приход без входной цены оценивать нечем: себестоимость в карточке 0.
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'in',
            'quantity' => 1,
            'date' => '2026-07-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createMovementValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', ['type' => 'in']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'wrong',
            'quantity' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'in',
            'quantity' => 1,
            'date' => 'не дата',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listMovementsFilters(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $this->receive($I, $productId, $warehouseId, 7, 2000, '2026-08-01');
        $this->issue($I, $productId, $warehouseId, 2, '2026-08-10');

        $I->sendGET('/stock-movements?productId=' . $productId . '&type=out');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = $this->data($I);
        Assert::assertIsArray($data);
        Assert::assertSame(1, $data['total']);
        Assert::assertSame('out', $data['items'][0]['type']);

        $I->sendGET('/stock-movements?productId=' . $productId . '&from=2026-08-05&to=2026-08-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(1, $this->data($I)['total']);

        $I->sendGET('/stock-movements?type=wrong');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function viewMovement(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $movementId = $this->receive($I, $productId, $warehouseId, 9, 3000, '2026-09-01');

        $I->sendGET('/stock-movements/' . $movementId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['id' => $movementId, 'type' => 'in', 'quantity' => 9, 'unitCost' => 3000],
        ]);
    }

    public function updateMovement(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $movementId = $this->receive($I, $productId, $warehouseId, 10, 45000, '2026-09-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock-movements/' . $movementId, ['quantity' => 8, 'unitCost' => 50000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['quantity' => 8, 'unitCost' => 50000]]);

        // Увеличение прихода обратно до 10 обязано пройти: остаток «без себя»
        // равен нулю, а движение его и создаёт.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock-movements/' . $movementId, ['quantity' => 10]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateIssueBeyondBalanceFails(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $this->receive($I, $productId, $warehouseId, 10, 1000, '2026-09-20');
        $issueId = $this->issue($I, $productId, $warehouseId, 8, '2026-09-21');

        // Остаток без этого расхода — 10 шт, увеличение расхода до 12 недопустимо.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock-movements/' . $issueId, ['quantity' => 12]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function updateMovementWithoutFieldsFails(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $movementId = $this->receive($I, $productId, $warehouseId, 5, 1000, '2026-09-22');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock-movements/' . $movementId, []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function updateUnknownMovementReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock-movements/99999999', ['quantity' => 1]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function updateAdjustmentMovementFails(ApiTester $I): void
    {
        // Инвентаризация задана разницей «факт − учёт»: её правка ломает сходимость.
        $productId = $this->makeProduct($I, $this->uniqueSku(), ['costPrice' => 5000]);
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $this->receive($I, $productId, $warehouseId, 10, 5000, '2026-10-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'adjustment',
            'quantity' => -2,
            'date' => '2026-10-02',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $movementId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock-movements/' . $movementId, ['quantity' => 1]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function deleteMovement(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $movementId = $this->receive($I, $productId, $warehouseId, 5, 1000, '2026-11-01');

        $I->sendDELETE('/stock-movements/' . $movementId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/stock-movements/' . $movementId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteReceiptStillCoveredByIssueFails(ApiTester $I): void
    {
        // Приход удалить нельзя: без него остаток ушёл бы в минус.
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $receiptId = $this->receive($I, $productId, $warehouseId, 5, 1000, '2026-12-01');
        $this->issue($I, $productId, $warehouseId, 5, '2026-12-02');

        $I->sendDELETE('/stock-movements/' . $receiptId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function deleteUnknownMovementReturnsNotFound(ApiTester $I): void
    {
        $I->sendDELETE('/stock-movements/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    // ------------------------------------------------------- Оценка запасов

    public function inventoryValuationUsesMovingAverage(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, $this->uniqueSku());
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $this->receive($I, $productId, $warehouseId, 10, 45000, '2027-01-05');
        $this->receive($I, $productId, $warehouseId, 10, 55000, '2027-01-10');
        $this->issue($I, $productId, $warehouseId, 5, '2027-01-15');

        $I->sendGET('/reports/inventory-valuation?warehouseId=' . $warehouseId . '&asOf=2027-01-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'asOf' => '2027-01-31',
                'method' => 'moving_average',
                'totalQuantity' => 15,
                'productCount' => 1,
                'items' => [
                    [
                        'productId' => (int) $productId,
                        'warehouseId' => (int) $warehouseId,
                        'quantity' => 15,
                        'averageUnitCost' => 50000,
                        'totalValue' => 750000,
                    ],
                ],
            ],
        ]);
    }

    public function inventoryValuationForUnknownWarehouseReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/reports/inventory-valuation?warehouseId=99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function inventoryValuationValidationFails(ApiTester $I): void
    {
        $I->sendGET('/reports/inventory-valuation?asOf=не дата');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/inventory-valuation?warehouseId=0');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function productCostZeroAndUnsetAreDistinct(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', ['sku' => $this->uniqueSku(), 'name' => 'Без себестоимости']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['costPrice' => 0, 'costPriceSet' => false]]);
        $unsetId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', [
            'sku' => $this->uniqueSku(),
            'name' => 'Нулевая себестоимость',
            'costPrice' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['costPrice' => 0, 'costPriceSet' => true]]);
        $zeroId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $zeroId, ['costPrice' => -1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $zeroId, ['costPrice' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['costPrice' => 0, 'costPriceSet' => false]]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $unsetId, ['costPrice' => 0]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['costPrice' => 0, 'costPriceSet' => true]]);
    }

    public function productCostFlowsToBalancesAndValuationWithoutReceipt(ApiTester $I): void
    {
        $sku = $this->uniqueSku();
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', [
            'sku' => $sku,
            'name' => 'Товар с начальным остатком',
            'costPrice' => 40000,
            'warehouseId' => (int) $warehouseId,
            'quantity' => 5,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['costPrice' => 40000, 'costPriceSet' => true]]);
        $productId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/stock/balances?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                [
                    'productId' => (int) $productId,
                    'quantity' => 5,
                    'costPrice' => 40000,
                    'costPriceSet' => true,
                    'averageUnitCost' => 40000,
                    'totalValue' => 200000,
                    'valuationAvailable' => true,
                ],
            ],
        ]);

        $I->sendGET('/reports/inventory-valuation?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'missingCostCount' => 0,
                'items' => [[
                    'productId' => (int) $productId,
                    'quantity' => 5,
                    'averageUnitCost' => 40000,
                    'totalValue' => 200000,
                    'costPriceSet' => true,
                    'valuationAvailable' => true,
                ]],
            ],
        ]);

        // Изменение себестоимости сразу отражается на остатке без новых движений.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $productId, ['costPrice' => 55000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/stock/balances?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [['productId' => (int) $productId, 'averageUnitCost' => 55000, 'totalValue' => 275000]],
        ]);
    }

    public function receiveUsesProductCostAndAllowsExplicitZero(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $productId = $this->makeProduct($I, $this->uniqueSku(), ['costPrice' => 32000]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'in',
            'quantity' => 4,
            'date' => '2027-02-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['unitCost' => 32000]]);

        $zeroProductId = $this->makeProduct($I, $this->uniqueSku(), ['costPrice' => 0]);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $zeroProductId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'in',
            'quantity' => 2,
            'unitCost' => 0,
            'date' => '2027-02-02',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['unitCost' => 0]]);

        $I->sendGET('/stock/balances?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['productId' => (int) $zeroProductId, 'totalValue' => 0, 'valuationAvailable' => true],
                ['productId' => (int) $productId, 'totalValue' => 128000, 'valuationAvailable' => true],
            ],
        ]);
    }

    public function recalculateValuationIsIdempotentAndPreservesHistory(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I, $this->uniqueWarehouseName());
        $productId = $this->makeProduct($I, $this->uniqueSku(), ['costPrice' => 45000]);
        $movementId = $this->receive($I, $productId, $warehouseId, 10, 45000, '2027-03-05');

        // Явно заданная цена прихода сохраняется до явного пересчёта.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/products/' . $productId, ['costPrice' => 62000]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/reports/inventory-valuation?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['averageUnitCost' => 45000, 'totalValue' => 450000]]],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/recalculate-valuation', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'dryRun' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'dryRun' => true,
                'affectedPositions' => 1,
                'affectedMovements' => 1,
                'updatedPositions' => 0,
                'updatedMovements' => 0,
            ],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/recalculate-valuation', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'dryRun' => false,
                'affectedPositions' => 1,
                'affectedMovements' => 1,
                'updatedPositions' => 1,
                'updatedMovements' => 1,
            ],
        ]);

        $I->sendGET('/stock-movements/' . $movementId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['id' => $movementId, 'type' => 'in', 'quantity' => 10, 'date' => '2027-03-05', 'unitCost' => 62000],
        ]);

        $I->sendGET('/reports/inventory-valuation?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['averageUnitCost' => 62000, 'totalValue' => 620000]]],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/recalculate-valuation', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['affectedPositions' => 0, 'affectedMovements' => 0, 'updatedMovements' => 0],
        ]);

        $I->sendGET('/stock-movements?productId=' . $productId);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(1, $this->data($I)['total']);

        // Валидация и 404.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/recalculate-valuation', ['productId' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/recalculate-valuation', ['productId' => 99999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    // ------------------------------------------------------------------ RBAC

    public function accountantHasNoInventoryAccess(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));

        $I->sendGET('/products');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/warehouses');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/stock/balances');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/reports/inventory-valuation');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/recalculate-valuation', []);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Возвращаем admin-токен для следующих тестов набора.
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    public function managerHasInventoryAccess(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->sendGET('/products');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/warehouses');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/stock/balances');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/reports/inventory-valuation');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/recalculate-valuation', []);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    // -------------------------------------------------------------- Хелперы

    private function uniqueSku(): string
    {
        return 'SKU-' . bin2hex(random_bytes(6));
    }

    private function uniqueWarehouseName(): string
    {
        return 'Склад ' . bin2hex(random_bytes(5));
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function makeProduct(ApiTester $I, string $sku, array $extra = []): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', array_merge(['sku' => $sku, 'name' => 'Товар ' . $sku], $extra));

        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function makeWarehouse(ApiTester $I, ?string $name = null, ?string $address = null): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/warehouses', array_merge(
            ['name' => $name ?? $this->uniqueWarehouseName()],
            $address === null ? [] : ['address' => $address],
        ));

        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function receive(
        ApiTester $I,
        string $productId,
        string $warehouseId,
        int $quantity,
        int $unitCost,
        string $date = '2026-01-01',
    ): string {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'in',
            'quantity' => $quantity,
            'unitCost' => $unitCost,
            'date' => $date,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function issue(ApiTester $I, string $productId, string $warehouseId, int $quantity, string $date): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock-movements', [
            'productId' => (int) $productId,
            'warehouseId' => (int) $warehouseId,
            'type' => 'out',
            'quantity' => $quantity,
            'date' => $date,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    /**
     * @return mixed
     */
    private function data(ApiTester $I)
    {
        $decoded = json_decode((string) $I->grabResponse(), true);
        Assert::assertIsArray($decoded);

        return $decoded['data'] ?? null;
    }
}
