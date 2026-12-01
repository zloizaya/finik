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

use App\Module\Inventory\Domain\Entity\PurchaseRequestApproval;
use App\Module\Inventory\Domain\Repository\PurchaseRequestApprovalRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CyclePurchaseRequestApprovalRepository extends AbstractCycleRepository implements PurchaseRequestApprovalRepositoryInterface
{
    protected function entityClass(): string
    {
        return PurchaseRequestApproval::class;
    }

    public function findByRequest(int $purchaseRequestId): array
    {
        /** @var Select<PurchaseRequestApproval> $select */
        $select = $this->repository()
            ->select()
            ->where('purchase_request_id', $purchaseRequestId)
            ->orderBy('step', 'ASC')
            ->orderBy('id', 'ASC');

        /** @var list<PurchaseRequestApproval> $approvals */
        $approvals = iterator_to_array($select->fetchAll(), false);

        return $approvals;
    }

    public function findByRequestForUpdate(int $purchaseRequestId): array
    {
        /** @var Select<PurchaseRequestApproval> $select */
        $select = $this->repository()
            ->select()
            ->where('purchase_request_id', $purchaseRequestId)
            ->orderBy('step', 'ASC')
            ->orderBy('id', 'ASC')
            ->forUpdate();

        /** @var list<PurchaseRequestApproval> $approvals */
        $approvals = iterator_to_array($select->fetchAll(), false);

        return $approvals;
    }

    public function saveAll(iterable $approvals): void
    {
        $this->persistAll($approvals);
    }

    public function deleteByRequest(int $purchaseRequestId): void
    {
        foreach ($this->findByRequest($purchaseRequestId) as $approval) {
            $this->deleteEntity($approval);
        }
    }
}
