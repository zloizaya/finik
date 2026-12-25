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

use App\Module\Inventory\Domain\Entity\Stock;
use App\Module\Inventory\Domain\Repository\StockRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleStockRepository extends AbstractCycleRepository implements StockRepositoryInterface
{
    protected function entityClass(): string
    {
        return Stock::class;
    }

    public function findById(int $id): ?Stock
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof Stock ? $entity : null;
    }

    public function findByProductWarehouse(int $productId, int $warehouseId): ?Stock
    {
        $entity = $this->repository()->findOne([
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
        ]);

        return $entity instanceof Stock ? $entity : null;
    }

    public function lockByProductWarehouse(int $productId, int $warehouseId): ?Stock
    {
        /** @var Select<Stock> $select */
        $select = $this->repository()->select()
            ->where('product_id', $productId)
            ->andWhere('warehouse_id', $warehouseId)
            ->forUpdate();

        $entity = $select->fetchOne();

        return $entity instanceof Stock ? $entity : null;
    }

    /**
     * @return list<Stock>
     */
    public function findAll(?int $warehouseId = null, ?int $productId = null): array
    {
        /** @var Select<Stock> $select */
        $select = $this->repository()->select();
        if ($warehouseId !== null) {
            $select->where('warehouse_id', $warehouseId);
        }
        if ($productId !== null) {
            $select->andWhere('product_id', $productId);
        }
        $select->orderBy('id', 'ASC');

        /** @var list<Stock> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(Stock $stock): void
    {
        $this->persist($stock);
    }

    public function delete(Stock $stock): void
    {
        $this->deleteEntity($stock);
    }

    public function deleteAll(): void
    {
        foreach ($this->findAll() as $stock) {
            $this->deleteEntity($stock);
        }
    }
}
