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

namespace App\Module\Inventory\Infrastructure\Repository;

use App\Module\Inventory\Domain\Entity\StockMovement;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function array_filter;
use function array_key_exists;
use function array_values;
use function iterator_to_array;

/**
 * Движения по складам.
 *
 * Остатки и оценка считаются итерацией по движениям в PHP (raw-SQL в проекте
 * запрещён) — выборки всегда с явной сортировкой.
 */
final class CycleStockMovementRepository extends AbstractCycleRepository implements StockMovementRepositoryInterface
{
    protected function entityClass(): string
    {
        return StockMovement::class;
    }

    public function findById(int $id): ?StockMovement
    {
        $movement = $this->repository()->findByPK($id);

        return $movement instanceof StockMovement ? $movement : null;
    }

    public function findByDeal(int $dealId): array
    {
        /** @var list<StockMovement> $movements */
        $movements = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', $dealId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $movements;
    }

    public function lockPair(int $productId, int $warehouseId): void
    {
        // Блокируем последнее движение пары: сериализует параллельные операции
        // с одним остатком. Пустая пара — блокировать нечего (no-op).
        $this->repository()
            ->select()
            ->where('product_id', $productId)
            ->andWhere('warehouse_id', $warehouseId)
            ->orderBy('id', 'DESC')
            ->forUpdate()
            ->fetchOne();
    }

    public function findAll(): array
    {
        /** @var list<StockMovement> $movements */
        $movements = iterator_to_array(
            $this->repository()->select()->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $movements;
    }

    public function findPage(
        PaginationParams $params,
        ?int $productId = null,
        ?int $warehouseId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($productId, $warehouseId, $type, $from, $to),
            ['date' => 'DESC', 'id' => 'DESC'],
            $params,
        );
    }

    public function findQuantity(
        int $productId,
        int $warehouseId,
        ?DateTimeImmutable $asOf = null,
        ?int $excludeMovementId = null,
    ): int {
        // Учитываем и перемещения: склад может быть источником (warehouse_id)
        // или получателем (to_warehouse_id).
        $select = $this->criteriaSelect($productId, null, null, null, $asOf);

        // Исключение движения нужно для проверки целостности остатка при правке и
        // удалении: считаем остаток «без себя» и сравниваем с новым значением.
        if ($excludeMovementId !== null) {
            $select->andWhere('id', '!=', $excludeMovementId);
        }

        $quantity = 0;
        foreach ($select->fetchAll() as $movement) {
            /** @var StockMovement $movement */
            $quantity += $movement->signedQuantityForWarehouse($warehouseId);
        }

        return $quantity;
    }

    public function findQuantityPairs(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): array
    {
        /** @var array<string, array{productId: int, warehouseId: int, quantity: int}> $pairs */
        $pairs = [];

        foreach ($this->criteriaSelect(null, null, null, null, $asOf)->fetchAll() as $movement) {
            /** @var StockMovement $movement */
            $productId = $movement->getProduct()->getId() ?? 0;
            $sourceWarehouseId = $movement->getWarehouse()->getId() ?? 0;

            /** @var array<int, int> $legs */
            $legs = [];
            if ($movement->getTypeEnum() === \App\Module\Inventory\Domain\Enum\StockMovementType::MOVE) {
                $legs[$sourceWarehouseId] = -$movement->getQuantity();
                $destinationId = $movement->getToWarehouseId();
                if ($destinationId !== null) {
                    $legs[$destinationId] = $movement->getQuantity();
                }
            } else {
                $legs[$sourceWarehouseId] = $movement->getSignedQuantity();
            }

            foreach ($legs as $movementWarehouseId => $delta) {
                if ($warehouseId !== null && $movementWarehouseId !== $warehouseId) {
                    continue;
                }
                $key = $productId . ':' . $movementWarehouseId;
                if (!array_key_exists($key, $pairs)) {
                    $pairs[$key] = [
                        'productId' => $productId,
                        'warehouseId' => $movementWarehouseId,
                        'quantity' => 0,
                    ];
                }
                $pairs[$key]['quantity'] += $delta;
            }
        }

        $result = [];
        foreach ($pairs as $pair) {
            $result[] = $pair;
        }

        return $result;
    }

    public function findSignedQuantities(int $productId, int $warehouseId): array
    {
        $select = $this->criteriaSelect($productId, null, null, null, null);
        $select->orderBy('date', 'ASC')->orderBy('id', 'ASC');

        $rows = [];
        foreach ($select->fetchAll() as $movement) {
            /** @var StockMovement $movement */
            $signed = $movement->signedQuantityForWarehouse($warehouseId);
            if ($signed === 0) {
                continue;
            }
            $rows[] = [
                'id' => $movement->getId() ?? 0,
                'date' => $movement->getDate()->format('Y-m-d'),
                'signedQuantity' => $signed,
            ];
        }

        return $rows;
    }

    public function findForValuation(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): array
    {
        $select = $this->criteriaSelect(null, null, null, null, $asOf);
        $select->orderBy('date', 'ASC')->orderBy('id', 'ASC');

        /** @var list<StockMovement> $movements */
        $movements = iterator_to_array($select->fetchAll(), false);

        if ($warehouseId !== null) {
            $movements = array_values(array_filter(
                $movements,
                static fn (StockMovement $movement): bool => ($movement->getWarehouse()->getId() === $warehouseId)
                    || ($movement->getToWarehouseId() === $warehouseId),
            ));
        }

        return $movements;
    }

    public function hasAny(?int $productId = null, ?int $warehouseId = null): bool
    {
        /** @var Select<StockMovement> $select */
        $select = $this->repository()->select();

        if ($productId !== null) {
            $select->andWhere('product_id', $productId);
        }

        if ($warehouseId !== null) {
            foreach ($select->fetchAll() as $movement) {
                /** @var StockMovement $movement */
                if ($movement->getWarehouse()->getId() === $warehouseId
                    || $movement->getToWarehouseId() === $warehouseId
                ) {
                    return true;
                }
            }

            return false;
        }

        return $select->count() > 0;
    }

    public function save(StockMovement $movement): void
    {
        $this->persist($movement);
    }

    public function delete(StockMovement $movement): void
    {
        $this->deleteEntity($movement);
    }

    public function deleteAll(): void
    {
        /** @var StockMovement $movement */
        foreach ($this->repository()->findAll() as $movement) {
            $this->deleteEntity($movement);
        }
    }

    /**
     * @return Select<StockMovement>
     */
    private function criteriaSelect(
        ?int $productId,
        ?int $warehouseId,
        ?string $type,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
    ): Select {
        /** @var Select<StockMovement> $select */
        $select = $this->repository()->select();

        if ($productId !== null) {
            $select->andWhere('product_id', $productId);
        }

        if ($warehouseId !== null) {
            $select->andWhere('warehouse_id', $warehouseId);
        }

        if ($type !== null) {
            $select->andWhere('type', $type);
        }

        if ($from !== null) {
            $select->andWhere('date', '>=', $from);
        }

        if ($to !== null) {
            $select->andWhere('date', '<=', $to);
        }

        return $select;
    }
}
