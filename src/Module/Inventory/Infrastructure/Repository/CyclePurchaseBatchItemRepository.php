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

use App\Module\Inventory\Domain\Entity\PurchaseBatchItem;
use App\Module\Inventory\Domain\Repository\PurchaseBatchItemRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CyclePurchaseBatchItemRepository extends AbstractCycleRepository implements PurchaseBatchItemRepositoryInterface
{
    protected function entityClass(): string
    {
        return PurchaseBatchItem::class;
    }

    public function findByBatch(int $purchaseBatchId): array
    {
        /** @var Select<PurchaseBatchItem> $select */
        $select = $this->repository()
            ->select()
            ->where('purchase_batch_id', $purchaseBatchId)
            ->orderBy('id', 'ASC');

        /** @var list<PurchaseBatchItem> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(PurchaseBatchItem $item): void
    {
        $this->persist($item);
    }

    public function saveAll(iterable $items): void
    {
        $this->persistAll($items);
    }
}
