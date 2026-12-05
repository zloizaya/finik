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

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealItem;
use App\Module\Deal\Domain\Repository\DealItemRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleDealItemRepository extends AbstractCycleRepository implements DealItemRepositoryInterface
{
    protected function entityClass(): string
    {
        return DealItem::class;
    }

    public function findById(int $id): ?DealItem
    {
        $item = $this->repository()->findByPK($id);

        return $item instanceof DealItem ? $item : null;
    }

    public function findByDeal(int $dealId): array
    {
        /** @var list<DealItem> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', $dealId)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function maxSortOrder(int $dealId): int
    {
        $items = $this->findByDeal($dealId);
        $max = 0;
        foreach ($items as $item) {
            $max = max($max, $item->getSortOrder());
        }

        return $max;
    }

    public function findByExternalId(int $dealId, string $externalId): array
    {
        /** @var list<DealItem> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', $dealId)
                ->where('external_id', $externalId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function save(DealItem $item): void
    {
        $this->persist($item);
    }

    public function delete(DealItem $item): void
    {
        $this->deleteEntity($item);
    }

    public function deleteByDeal(int $dealId): void
    {
        foreach ($this->findByDeal($dealId) as $item) {
            $this->deleteEntity($item);
        }
    }
}
