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
     */
    public function calculate(
        array $movements,
        ?Warehouse $warehouseFilter = null,
        ?string $asOf = null,
        array $warehousesById = [],
    ): InventoryValuation {
        /** @var array<int, array{product: Product, warehouse: Warehouse, qty: int, value: int, count: int}> $state */
        $state = [];

        foreach ($movements as $movement) {
            $product = $movement->getProduct();
            $type = $movement->getTypeEnum();
            $unitCost = $movement->getUnitCost() ?? $product->getCostPrice();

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
                    ];
                }

                $entry = $state[$key];
                $qtyBefore = $entry['qty'];

                if ($leg['incoming']) {
                    // Приход: стоимость пополняется по входной цене, средняя пересчитывается.
                    $entry['qty'] = $qtyBefore + $leg['quantity'];
                    $entry['value'] = $entry['value'] + $leg['quantity'] * $unitCost;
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
                    }
                }

                $entry['count']++;
                $state[$key] = $entry;
            }
        }

        $items = [];
        $totalValue = 0;
        $totalQuantity = 0;

        foreach ($state as $entry) {
            $qty = $entry['qty'];
            $value = $entry['value'];
            $average = $qty > 0 ? Rounding::halfUp($value, $qty) : 0;

            $items[] = new InventoryValuationItem(
                product: $entry['product'],
                warehouse: $entry['warehouse'],
                quantity: $qty,
                averageUnitCost: $average,
                totalValue: $value,
                movementCount: $entry['count'],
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
