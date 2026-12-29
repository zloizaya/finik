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

use function array_column;
use function array_map;
use function array_merge;
use function bin2hex;
use function dirname;
use function exec;
use function http_build_query;
use function json_decode;
use function random_bytes;

/**
 * Расширенные фильтры товаров, справочники фильтров и предпросмотр SKU.
 */
final class ProductFiltersCest
{
    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii inventory:clear 2>&1');
    }

    public function combinedFiltersSortPaginationAndValidation(ApiTester $I): void
    {
        $marker = 'flt' . bin2hex(random_bytes(4));
        $warehouseId = $this->makeWarehouse($I, 'Склад фильтров ' . $marker);
        $folderId = $this->makeFolder($I, 'Папка фильтров ' . $marker);

        $firstId = $this->makeProduct($I, 'PF-A-' . $marker, [
            'name' => $marker . ' Болт М8',
            'unit' => 'шт',
            'costPrice' => 10000,
            'salePrice' => 20000,
            'vatRate' => 20,
            'article' => 'ART-' . $marker,
            'code' => 'CODE-' . $marker,
            'barcodes' => ['460' . $marker],
            'trackingType' => 'GROCERY',
            'vatEnabled' => true,
            'minStock' => 5,
            'warehouseId' => $warehouseId,
            'quantity' => 7,
            'folderId' => $folderId,
        ]);
        $secondId = $this->makeProduct($I, 'PF-B-' . $marker, [
            'name' => $marker . ' Болт М10',
            'unit' => 'шт',
            'costPrice' => 15000,
            'salePrice' => 25000,
            'vatRate' => 20,
            'vatEnabled' => false,
            'minStock' => 3,
        ]);
        $thirdId = $this->makeProduct($I, 'PF-C-' . $marker, [
            'name' => $marker . ' Гайка М8',
            'unit' => 'кг',
            'costPrice' => 30000,
            'salePrice' => 35000,
            'isWeighted' => true,
            'isSerialTrackable' => true,
            'trackingType' => 'MEDICAL_DEVICES',
            'isActive' => false,
            'writeOffStock' => false,
        ]);

        // Многотокенный q + статус + сортировка по имени + пагинация.
        $I->sendGET('/products?' . http_build_query([
            'q' => $marker . ' болт',
            'status' => 'active',
            'sort' => 'name',
            'order' => 'desc',
            'page' => 1,
            'perPage' => 1,
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $page = $this->data($I);
        Assert::assertIsArray($page);
        Assert::assertSame(2, $page['total']);
        Assert::assertSame(1, $page['page']);
        Assert::assertSame(1, $page['perPage']);
        Assert::assertSame(2, $page['pages']);
        Assert::assertCount(1, $page['items']);
        Assert::assertSame($marker . ' Болт М10', $page['items'][0]['name']);

        $I->sendGET('/products?' . http_build_query([
            'q' => $marker . ' болт',
            'status' => 'active',
            'sort' => 'name',
            'order' => 'desc',
            'page' => 2,
            'perPage' => 1,
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $page2 = $this->data($I);
        Assert::assertIsArray($page2);
        Assert::assertCount(1, $page2['items']);
        Assert::assertSame($marker . ' Болт М8', $page2['items'][0]['name']);

        // Сортировка по остатку: у второго товара остатка нет.
        $I->sendGET('/products?' . http_build_query([
            'q' => $marker,
            'status' => 'active',
            'sort' => 'quantity',
            'order' => 'asc',
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $byQuantity = $this->data($I);
        Assert::assertIsArray($byQuantity);
        Assert::assertSame(2, $byQuantity['total']);
        Assert::assertSame($secondId, (int) $byQuantity['items'][0]['id']);
        Assert::assertSame($firstId, (int) $byQuantity['items'][1]['id']);

        // Фильтры по складу/остаткам/ценам/НДС/единице/маркировке/папке.
        $cases = [
            [['q' => $marker, 'inStock' => 'true'], 1, $firstId],
            // Совместимость с legacy-форматом булевых query-параметров.
            [['q' => $marker, 'inStock' => '1'], 1, $firstId],
            [['q' => $marker, 'warehouseId' => $warehouseId, 'inStock' => 'true'], 1, $firstId],
            [['q' => $marker, 'quantityFrom' => 5, 'quantityTo' => 10], 1, $firstId],
            [['q' => $marker, 'costFrom' => 20000, 'costTo' => 35000], 1, $thirdId],
            [['q' => $marker, 'saleFrom' => 20000, 'saleTo' => 25000], 2, null],
            [['q' => $marker, 'vatEnabled' => 'false'], 1, $secondId],
            [['q' => $marker, 'vatRate' => 20], 2, null],
            [['q' => $marker, 'unit' => 'кг'], 1, $thirdId],
            [['q' => $marker, 'trackingType' => 'GROCERY'], 1, $firstId],
            [['q' => $marker, 'folderId' => $folderId], 1, $firstId],
            [['q' => $marker, 'isWeighted' => 'true'], 1, $thirdId],
            [['q' => $marker, 'isSerialTrackable' => 'true'], 1, $thirdId],
            [['q' => $marker, 'writeOffStock' => 'false'], 1, $thirdId],
            [['q' => $marker, 'minStockState' => 'above'], 1, $firstId],
            [['q' => $marker, 'minStockState' => 'below'], 1, $secondId],
            [['q' => $marker, 'article' => 'ART-' . $marker], 1, $firstId],
            [['q' => $marker, 'code' => 'CODE-' . $marker], 1, $firstId],
            [['q' => $marker, 'barcode' => '460' . $marker], 1, $firstId],
            [['q' => $marker, 'status' => 'archived'], 1, $thirdId],
            [['q' => $marker, 'status' => 'all'], 3, null],
            [['q' => $marker . ' архив'], 1, $thirdId],
        ];

        foreach ($cases as [$query, $expectedTotal, $expectedId]) {
            $I->sendGET('/products?' . http_build_query($query));
            $I->seeResponseCodeIs(HttpCode::OK);
            $data = $this->data($I);
            Assert::assertIsArray($data);
            Assert::assertSame($expectedTotal, $data['total'], 'Неверное количество: ' . http_build_query($query));
            if ($expectedId !== null) {
                Assert::assertSame($expectedId, (int) $data['items'][0]['id'], 'Неверный товар: ' . http_build_query($query));
            }
        }

        // Без остатка на выбранном складе — товары без стока, но не первый.
        $I->sendGET('/products?' . http_build_query([
            'q' => $marker,
            'warehouseId' => $warehouseId,
            'inStock' => 'false',
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $notInStock = $this->data($I);
        Assert::assertIsArray($notInStock);
        Assert::assertSame(2, $notInStock['total']);
        Assert::assertNotContains($firstId, array_map('intval', array_column($notInStock['items'], 'id')));

        // Валидация: недопустимые значения и перевёрнутые диапазоны — 422.
        $invalidQueries = [
            'status=deleted',
            'minStockState=equal',
            'sort=price',
            'order=up',
            'quantityFrom=10&quantityTo=5',
            'costFrom=100&costTo=50',
            'saleFrom=100&saleTo=50',
            'quantityFrom=-1',
            'vatRate=101',
            'warehouseId=0',
            'folderId=0',
            'inStock=maybe',
            'vatEnabled=yes',
        ];
        foreach ($invalidQueries as $query) {
            $I->sendGET('/products?' . $query);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
            $I->seeResponseContainsJson(['status' => 'failed']);
        }
    }

    public function filterOptionsReturnsDictionaries(ApiTester $I): void
    {
        $marker = 'opt' . bin2hex(random_bytes(4));
        $folderName = 'Папка опций ' . $marker;
        $warehouseName = 'Склад опций ' . $marker;
        $folderId = $this->makeFolder($I, $folderName);
        $warehouseId = $this->makeWarehouse($I, $warehouseName);
        $this->makeProduct($I, 'OPT-' . $marker, [
            'name' => 'Товар опций ' . $marker,
            'unit' => 'мешок',
            'folderId' => $folderId,
        ]);

        $I->sendGET('/products/filter-options');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $this->data($I);
        Assert::assertIsArray($data);
        Assert::assertContains('мешок', $data['units']);
        Assert::assertContains(['id' => $folderId, 'name' => $folderName], $data['folders']);
        Assert::assertContains(['id' => $warehouseId, 'name' => $warehouseName], $data['warehouses']);
        Assert::assertNotEmpty($data['trackingTypes']);
        $trackingValues = array_column($data['trackingTypes'], 'value');
        Assert::assertContains('NOT_TRACKED', $trackingValues);
        Assert::assertContains('GROCERY', $trackingValues);
        Assert::assertContains('CHEMISTRY', $trackingValues);
        foreach ($data['trackingTypes'] as $type) {
            Assert::assertArrayHasKey('value', $type);
            Assert::assertArrayHasKey('label', $type);
            Assert::assertIsString($type['label']);
            Assert::assertNotSame('', $type['label']);
        }
    }

    public function nextSkuPatternAndUniqueness(ApiTester $I): void
    {
        $I->sendGET('/products/next-sku');
        $I->seeResponseCodeIs(HttpCode::OK);
        $first = $this->data($I);
        Assert::assertIsArray($first);
        Assert::assertIsString($first['sku']);
        Assert::assertMatchesRegularExpression('/^SKU-\d{4,}$/', $first['sku']);

        // Предпросмотр не расходует счётчик: без создания товара SKU тот же.
        $I->sendGET('/products/next-sku');
        $I->seeResponseCodeIs(HttpCode::OK);
        $again = $this->data($I);
        Assert::assertIsArray($again);
        Assert::assertSame($first['sku'], $again['sku']);

        $firstId = $this->makeProduct($I, (string) $first['sku'], ['name' => 'Товар SKU 1']);

        $I->sendGET('/products/next-sku');
        $I->seeResponseCodeIs(HttpCode::OK);
        $second = $this->data($I);
        Assert::assertIsArray($second);
        Assert::assertIsString($second['sku']);
        Assert::assertMatchesRegularExpression('/^SKU-\d{4,}$/', $second['sku']);
        Assert::assertNotSame($first['sku'], $second['sku']);

        // Свободный SKU реально принимается при создании товара.
        $secondId = $this->makeProduct($I, (string) $second['sku'], ['name' => 'Товар SKU 2']);

        $I->sendGET('/products/next-sku');
        $I->seeResponseCodeIs(HttpCode::OK);
        $third = $this->data($I);
        Assert::assertIsArray($third);
        Assert::assertIsString($third['sku']);
        Assert::assertMatchesRegularExpression('/^SKU-\d{4,}$/', $third['sku']);
        Assert::assertNotSame($first['sku'], $third['sku']);
        Assert::assertNotSame($second['sku'], $third['sku']);
        Assert::assertNotSame($firstId, $secondId);
    }

    private function makeProduct(ApiTester $I, string $sku, array $extra = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', array_merge([
            'sku' => $sku,
            'name' => 'Товар ' . $sku,
            'unit' => 'шт',
        ], $extra));

        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function makeWarehouse(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/warehouses', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function makeFolder(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/product-folders', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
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
