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

use App\Module\Inventory\Domain\Entity\StockReceiptItem;
use App\Module\Inventory\Domain\Repository\StockReceiptItemRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleStockReceiptItemRepository extends AbstractCycleRepository implements StockReceiptItemRepositoryInterface
{
    protected function entityClass(): string
    {
        return StockReceiptItem::class;
    }

    public function findById(int $id): ?StockReceiptItem
    {
        $item = $this->repository()->findByPK($id);

        return $item instanceof StockReceiptItem ? $item : null;
    }

    public function findByReceipt(int $receiptId): array
    {
        /** @var Select<StockReceiptItem> $select */
        $select = $this->repository()
            ->select()
            ->where('receipt_id', $receiptId)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC');

        /** @var list<StockReceiptItem> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(StockReceiptItem $item): void
    {
        $this->persist($item);
    }

    public function saveAll(iterable $items): void
    {
        $this->persistAll($items);
    }

    public function deleteByReceipt(int $receiptId): void
    {
        foreach ($this->findByReceipt($receiptId) as $item) {
            $this->deleteEntity($item);
        }
    }
}
