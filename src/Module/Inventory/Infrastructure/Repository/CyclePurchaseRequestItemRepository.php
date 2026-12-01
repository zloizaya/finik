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

use App\Module\Inventory\Domain\Entity\PurchaseRequestItem;
use App\Module\Inventory\Domain\Repository\PurchaseRequestItemRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CyclePurchaseRequestItemRepository extends AbstractCycleRepository implements PurchaseRequestItemRepositoryInterface
{
    protected function entityClass(): string
    {
        return PurchaseRequestItem::class;
    }

    public function findById(int $id): ?PurchaseRequestItem
    {
        $item = $this->repository()->findByPK($id);

        return $item instanceof PurchaseRequestItem ? $item : null;
    }

    public function findByIdsForUpdate(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var Select<PurchaseRequestItem> $select */
        $select = $this->repository()
            ->select()
            ->where('id', 'IN', $ids)
            ->orderBy('id', 'ASC')
            ->forUpdate();

        /** @var list<PurchaseRequestItem> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function findByRequest(int $purchaseRequestId): array
    {
        /** @var Select<PurchaseRequestItem> $select */
        $select = $this->repository()
            ->select()
            ->where('purchase_request_id', $purchaseRequestId)
            ->orderBy('id', 'ASC');

        /** @var list<PurchaseRequestItem> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(PurchaseRequestItem $item): void
    {
        $this->persist($item);
    }

    public function saveAll(iterable $items): void
    {
        $this->persistAll($items);
    }

    public function deleteByRequest(int $purchaseRequestId): void
    {
        foreach ($this->findByRequest($purchaseRequestId) as $item) {
            $this->deleteEntity($item);
        }
    }
}
