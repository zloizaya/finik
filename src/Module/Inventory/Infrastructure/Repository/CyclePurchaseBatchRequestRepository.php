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

use App\Module\Inventory\Domain\Entity\PurchaseBatchRequest;
use App\Module\Inventory\Domain\Repository\PurchaseBatchRequestRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CyclePurchaseBatchRequestRepository extends AbstractCycleRepository implements PurchaseBatchRequestRepositoryInterface
{
    protected function entityClass(): string
    {
        return PurchaseBatchRequest::class;
    }

    public function findByBatch(int $purchaseBatchId): array
    {
        /** @var Select<PurchaseBatchRequest> $select */
        $select = $this->repository()
            ->select()
            ->where('purchase_batch_id', $purchaseBatchId)
            ->orderBy('id', 'ASC');

        /** @var list<PurchaseBatchRequest> $links */
        $links = iterator_to_array($select->fetchAll(), false);

        return $links;
    }

    public function saveAll(iterable $links): void
    {
        $this->persistAll($links);
    }
}
