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

namespace App\Module\Inventory\Domain\Service;

use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Entity\StockMovement;
use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\ValueObject\InventoryValuation;
use App\Module\Inventory\Domain\ValueObject\InventoryValuationItem;
use App\Shared\Domain\Money\Rounding;

use function array_key_exists;
use function count;

/**
 * Оценка запасов методом скользящего среднего (moving weighted average).
 *
 * Алгоритм — один проход по движениям в хронологическом порядке:
 * приход добавляет количество и стоимость, расход и инвентаризация уменьшают
 * стоимость пропорционально текущему остатку (средняя цена при этом не меняется).
 * Округление — целочисленное half-up, как в остальных доменных расчётах.
 *
 * Валютная конвертация сознательно не выполняется: у товара нет валюты,
 * учёт ведётся в валюте баланса (RUB).
 */
final class InventoryValuationCalculator
{
    /**
     * @param list<StockMovement> $movements хронологически отсортированные движения
     * @param array<int, Warehouse> $warehousesById справочник складов для плеча-получателя MOVE
     * @param list<array{product: Product, warehouse: Warehouse, quantity: int}> $stockItems
     *        остатки на складах без движений: оцениваются по учётной себестоимости товара
     */
    public function calculate(
        array $movements,
        ?Warehouse $warehouseFilter = null,
        ?string $asOf = null,
        array $warehousesById = [],
        array $stockItems = [],
    ): InventoryValuation {
        /** @var array<string, array{product: Product, warehouse: Warehouse, qty: int, value: int, count: int, missingCost: bool, method: string}> $state */
        $state = [];

        foreach ($movements as $movement) {
            $product = $movement->getProduct();
            $type = $movement->getTypeEnum();
            $explicitUnitCost = $movement->getUnitCost();
            $productCost = $product->getCostPriceOrNull();
            $unitCost = $explicitUnitCost ?? $productCost ?? 0;

            /**
             * Плечи движения: обычное движение затрагивает один склад,
             * перемещение — два (списание с источника и приход на получатель).
             *
             * @var list<array{warehouse: Warehouse, signed: int, incoming: bool, quantity: int}> $legs
             */
            $legs = [];
            if ($type === StockMovementType::MOVE) {
                $legs[] = [
                    'warehouse' => $movement->getWarehouse(),
                    'signed' => -$movement->getQuantity(),
                    'incoming' => false,
                    'quantity' => $movement->getQuantity(),
                ];
                $destinationId = $movement->getToWarehouseId();
                if ($destinationId !== null && isset($warehousesById[$destinationId])) {
                    $legs[] = [
                        'warehouse' => $warehousesById[$destinationId],
                        'signed' => $movement->getQuantity(),
                        'incoming' => true,
                        'quantity' => $movement->getQuantity(),
                    ];
                }
            } else {
                $legs[] = [
                    'warehouse' => $movement->getWarehouse(),
                    'signed' => $movement->getSignedQuantity(),
                    'incoming' => $type->isIncoming(),
                    'quantity' => $movement->getQuantity(),
                ];
            }

            foreach ($legs as $leg) {
                $warehouse = $leg['warehouse'];
                if ($warehouseFilter !== null && !self::isSameWarehouse($warehouse, $warehouseFilter)) {
                    continue;
                }

                // Оценка ведётся по паре «товар + склад»: та же номенклатура на разных
                // складах — разные остатки со своей средней себестоимостью.
                $key = self::entityKey($product) . ':' . self::entityKey($warehouse);

                if (!array_key_exists($key, $state)) {
                    $state[$key] = [
                        'product' => $product,
                        'warehouse' => $warehouse,
                        'qty' => 0,
                        'value' => 0,
                        'count' => 0,
                        'missingCost' => false,
                        'method' => 'moving_average',
                    ];
                }

                $entry = $state[$key];
                $qtyBefore = $entry['qty'];
                // Расход без собственной цены не требует себестоимости карточки:
                // он списывает пропорционально текущей средней. Недостача важна
                // только при поступлении или появлении остатка из нуля.
                $costMissing = false;

                if ($leg['incoming']) {
                    // Приход: стоимость пополняется по входной цене, средняя пересчитывается.
                    $entry['qty'] = $qtyBefore + $leg['quantity'];
                    $entry['value'] = $entry['value'] + $leg['quantity'] * $unitCost;
                    $costMissing = $type !== StockMovementType::MOVE
                        && $explicitUnitCost === null
                        && $productCost === null;
                } else {
                    $qtyAfter = $qtyBefore + $leg['signed'];
                    $entry['qty'] = $qtyAfter;

                    if ($qtyAfter <= 0) {
                        // Остаток обнулён или ушёл в минус — стоимость обнуляется,
                        // иначе «висящая» стоимость попадала бы в оценку.
                        $entry['value'] = 0;
                    } elseif ($qtyBefore > 0) {
                        // Расход/инвентаризация из положительного остатка: стоимость
                        // уменьшается пропорционально, средняя цена не меняется.
                        $entry['value'] = self::proportional($entry['value'], $qtyAfter, $qtyBefore);
                    } else {
                        // Остаток появился из отрицательного — оцениваем по себестоимости товара.
                        $entry['value'] = $qtyAfter * $unitCost;
                        $costMissing = $explicitUnitCost === null && $productCost === null;
                    }
                }

                if ($costMissing) {
                    $entry['missingCost'] = true;
                }
                $entry['count']++;
                $state[$key] = $entry;
            }
        }

        // Остатки без движений: стоимость = количество × учётная себестоимость товара.
        foreach ($stockItems as $stockItem) {
            $product = $stockItem['product'];
            $warehouse = $stockItem['warehouse'];
            if ($warehouseFilter !== null && !self::isSameWarehouse($warehouse, $warehouseFilter)) {
                continue;
            }
            $key = self::entityKey($product) . ':' . self::entityKey($warehouse);
            if (array_key_exists($key, $state)) {
                continue;
            }
            $qty = $stockItem['quantity'];
            $cost = $product->getCostPriceOrNull();
            $missing = $cost === null;
            $value = $missing || $qty <= 0 ? 0 : $qty * $cost;
            $state[$key] = [
                'product' => $product,
                'warehouse' => $warehouse,
                'qty' => $qty,
                'value' => $value,
                'count' => 0,
                'missingCost' => $missing,
                'method' => 'product_cost',
            ];
        }

        $items = [];
        $totalValue = 0;
        $totalQuantity = 0;
        $missingCostCount = 0;

        foreach ($state as $entry) {
            $qty = $entry['qty'];
            $available = !$entry['missingCost'];
            $value = $available ? $entry['value'] : 0;
            $average = $qty > 0 && $available ? Rounding::halfUp($value, $qty) : 0;
            if (!$available) {
                $missingCostCount++;
            }

            $items[] = new InventoryValuationItem(
                product: $entry['product'],
                warehouse: $entry['warehouse'],
                quantity: $qty,
                averageUnitCost: $average,
                totalValue: $value,
                movementCount: $entry['count'],
                costPriceSet: $entry['product']->hasCostPrice(),
                valuationAvailable: $available,
                valuationMethod: $entry['method'],
            );

            $totalValue += $value;
            $totalQuantity += $qty;
        }

        return new InventoryValuation(
            asOf: $asOf ?? (new \DateTimeImmutable('today'))->format('Y-m-d'),
            totalValue: $totalValue,
            totalQuantity: $totalQuantity,
            productCount: count($items),
            items: $items,
            missingCostCount: $missingCostCount,
        );
    }

    /**
     * Ключ группировки для сущности: id, а у несохранённой — идентичность объекта.
     * Иначе два несохранённых склада слились бы в один остаток с id = null.
     */
    private static function entityKey(Product|Warehouse $entity): string
    {
        $id = $entity->getId();

        return $id === null ? 'ref' . spl_object_id($entity) : 'id' . $id;
    }

    private static function isSameWarehouse(Warehouse $movementWarehouse, Warehouse $filter): bool
    {
        $filterId = $filter->getId();

        return $filterId === null
            ? $movementWarehouse === $filter
            : $movementWarehouse->getId() === $filterId;
    }

    /** Пропорциональное перераспределение стоимости без дробных копеек. */
    private static function proportional(int $value, int $qtyAfter, int $qtyBefore): int
    {
        return Rounding::halfUp($value * $qtyAfter, $qtyBefore);
    }

}
