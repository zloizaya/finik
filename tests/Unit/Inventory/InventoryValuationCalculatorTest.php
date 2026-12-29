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

namespace App\Tests\Unit\Inventory;

use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Entity\StockMovement;
use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Service\InventoryValuationCalculator;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;

final class InventoryValuationCalculatorTest extends Unit
{
    private Warehouse $main;
    private Warehouse $second;
    private Product $first;
    private Product $secondProduct;

    protected function _before(): void
    {
        $this->main = new Warehouse(name: 'Основной');
        $this->second = new Warehouse(name: 'Второй');
        $this->first = new Product(sku: 'SKU-1', name: 'Товар 1', unit: 'шт', costPrice: 4000, salePrice: 6000);
        $this->secondProduct = new Product(
            sku: 'SKU-2',
            name: 'Товар 2',
            unit: 'шт',
            costPrice: 3000,
            salePrice: 5000,
        );
    }

    public function testAverageCostIsInMinorUnitsNotCents(): void
    {
        // Приход 10 шт по 450,00 ₽ = 4500,00 ₽ = 450000 копеек.
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000),
        ]);

        $this->assertSame(450000, $valuation->totalValue);
        $this->assertSame(45000, $valuation->items[0]->averageUnitCost, 'Средняя = 45000 копеек, а не 4500000');
        $this->assertSame(10, $valuation->items[0]->quantity);
    }

    public function testIssueKeepsAverageCost(): void
    {
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000),
            $this->movement(StockMovementType::OUT, 4, '2026-01-10', 45000),
        ]);

        $item = $valuation->items[0];

        $this->assertSame(6, $item->quantity);
        $this->assertSame(270000, $item->totalValue, '6 шт × 450,00 ₽ = 2700,00 ₽');
        $this->assertSame(45000, $item->averageUnitCost, 'Средняя не меняется при расходе');
    }

    public function testSecondReceiptRecomputesAverage(): void
    {
        // 10 шт по 450,00 ₽ и 10 шт по 550,00 ₽ → средняя 500,00 ₽ при 20 шт.
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000),
            $this->movement(StockMovementType::IN, 10, '2026-01-10', 55000),
        ]);

        $item = $valuation->items[0];

        $this->assertSame(20, $item->quantity);
        $this->assertSame(1000000, $item->totalValue);
        $this->assertSame(50000, $item->averageUnitCost);
    }

    public function testFullIssueZeroesValue(): void
    {
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000),
            $this->movement(StockMovementType::OUT, 10, '2026-01-10', 45000),
        ]);

        $this->assertSame(0, $valuation->items[0]->quantity);
        $this->assertSame(0, $valuation->items[0]->totalValue, 'Нулевой остаток не должен тащить «висящую» стоимость');
        $this->assertSame(0, $valuation->totalValue);
    }

    public function testAdjustmentReducesValueProportionally(): void
    {
        // Инвентаризация: факт 8 вместо 10 → стоимость 8 × 450,00 ₽ = 3600,00 ₽.
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000),
            $this->movement(StockMovementType::ADJUSTMENT, -2, '2026-02-01', null),
        ]);

        $item = $valuation->items[0];

        $this->assertSame(8, $item->quantity);
        $this->assertSame(360000, $item->totalValue);
        $this->assertSame(45000, $item->averageUnitCost);
    }

    public function testAdjustmentIncreaseKeepsAverageCost(): void
    {
        // Найденный товар при инвентаризации оценивается по текущей средней:
        // 12 × 450,00 ₽ = 5400,00 ₽, ставка НДС и цена карточки тут не участвуют.
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000),
            // Цена инвентаризации не задана — берётся себестоимость карточки (4000).
            $this->movement(StockMovementType::ADJUSTMENT, 2, '2026-02-01'),
        ]);

        $item = $valuation->items[0];

        $this->assertSame(12, $item->quantity);
        $this->assertSame(540000, $item->totalValue);
        $this->assertSame(45000, $item->averageUnitCost);
    }

    public function testStockAppearingFromZeroIsValuedAtProductCost(): void
    {
        // Остатка не было — пропорционально распределять нечего, поэтому запас
        // оценивается по себестоимости из карточки товара (4000).
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::ADJUSTMENT, 5, '2026-02-01'),
        ]);

        $item = $valuation->items[0];

        $this->assertSame(5, $item->quantity);
        $this->assertSame(20000, $item->totalValue);
        $this->assertSame(4000, $item->averageUnitCost);
    }

    public function testSameProductOnDifferentWarehousesIsSeparateRow(): void
    {
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000, $this->main),
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 90000, $this->second),
        ]);

        $this->assertCount(2, $valuation->items, 'Одна номенклатура на двух складах — две строки');

        $byWarehouse = [];
        foreach ($valuation->items as $item) {
            $byWarehouse[(string) $item->warehouse?->getName()] = $item;
        }

        $this->assertSame(45000, $byWarehouse['Основной']->averageUnitCost);
        $this->assertSame(90000, $byWarehouse['Второй']->averageUnitCost);
        $this->assertSame(1350000, $valuation->totalValue);
    }

    public function testWarehouseFilterKeepsSingleRow(): void
    {
        $valuation = (new InventoryValuationCalculator())->calculate(
            [
                $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000, $this->main),
                $this->movement(StockMovementType::IN, 10, '2026-01-05', 90000, $this->second),
            ],
            $this->second,
        );

        $this->assertCount(1, $valuation->items);
        $this->assertSame('Второй', $valuation->items[0]->warehouse?->getName());
        $this->assertSame(900000, $valuation->totalValue);
    }

    public function testTotalsSumAllRows(): void
    {
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 45000),
            $this->movement(StockMovementType::IN, 4, '2026-01-06', 30000, $this->second, $this->secondProduct),
        ]);

        $this->assertSame(14, $valuation->totalQuantity);
        $this->assertSame(570000, $valuation->totalValue);
        $this->assertSame(2, $valuation->productCount);
    }

    public function testEmptyMovementsGiveEmptyValuation(): void
    {
        $valuation = (new InventoryValuationCalculator())->calculate([]);

        $this->assertSame([], $valuation->items);
        $this->assertSame(0, $valuation->totalValue);
        $this->assertSame(0, $valuation->productCount);
    }


    public function testStockWithoutMovementsUsesProductCost(): void
    {
        $valuation = (new InventoryValuationCalculator())->calculate([], null, null, [], [[
            'product' => $this->first,
            'warehouse' => $this->main,
            'quantity' => 7,
        ]]);

        $item = $valuation->items[0];
        $this->assertSame(7, $item->quantity);
        $this->assertSame(4000, $item->averageUnitCost);
        $this->assertSame(28000, $item->totalValue);
        $this->assertSame('product_cost', $item->valuationMethod);
        $this->assertTrue($item->valuationAvailable);
        $this->assertTrue($item->costPriceSet);
        $this->assertSame(28000, $valuation->totalValue);
        $this->assertSame(0, $valuation->missingCostCount);
    }

    public function testExplicitZeroProductCostIsAvailableAndZeroValued(): void
    {
        $free = new Product(sku: 'FREE', name: 'Бонус', unit: 'шт', costPrice: 0);
        $valuation = (new InventoryValuationCalculator())->calculate([], null, null, [], [[
            'product' => $free,
            'warehouse' => $this->main,
            'quantity' => 3,
        ]]);

        $item = $valuation->items[0];
        $this->assertTrue($item->costPriceSet);
        $this->assertTrue($item->valuationAvailable);
        $this->assertSame(0, $item->averageUnitCost);
        $this->assertSame(0, $item->totalValue);
        $this->assertSame(0, $valuation->missingCostCount);
    }

    public function testMissingProductCostFlagsValuationUnavailableAndNotSilentZero(): void
    {
        $noCost = new Product(sku: 'NOCOST', name: 'Без цены', unit: 'шт');
        $this->assertFalse($noCost->hasCostPrice());
        $this->assertNull($noCost->getCostPriceOrNull());

        $valuation = (new InventoryValuationCalculator())->calculate([], null, null, [], [[
            'product' => $noCost,
            'warehouse' => $this->main,
            'quantity' => 4,
        ]]);

        $item = $valuation->items[0];
        $this->assertFalse($item->costPriceSet);
        $this->assertFalse($item->valuationAvailable);
        $this->assertSame(0, $item->averageUnitCost);
        $this->assertSame(0, $item->totalValue);
        $this->assertSame(1, $valuation->missingCostCount);
    }

    public function testExplicitReceiptPriceIsPreservedAfterProductCostChange(): void
    {
        $this->first->changeCostPrice(9999);
        $valuation = (new InventoryValuationCalculator())->calculate([
            $this->movement(StockMovementType::IN, 10, '2026-01-05', 4500),
        ]);

        $item = $valuation->items[0];
        $this->assertSame(4500, $item->averageUnitCost);
        $this->assertSame(45000, $item->totalValue);
        $this->assertSame('moving_average', $item->valuationMethod);
        $this->assertSame(9999, $item->product->getCostPrice(), 'Учётная себестоимость изменилась, но оценка прихода — по явной цене');
    }

    private function movement(
        StockMovementType $type,
        int $quantity,
        string $date,
        ?int $unitCost = null,
        ?Warehouse $warehouse = null,
        ?Product $product = null,
    ): StockMovement {
        return new StockMovement(
            product: $product ?? $this->first,
            warehouse: $warehouse ?? $this->main,
            type: $type,
            quantity: $quantity,
            date: new DateTimeImmutable($date, new DateTimeZone('UTC')),
            unitCost: $unitCost,
        );
    }
}
