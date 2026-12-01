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

use App\Module\Inventory\Domain\Entity\PurchaseBatch;
use App\Module\Inventory\Domain\Repository\PurchaseBatchRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;

final class CyclePurchaseBatchRepository extends AbstractCycleRepository implements PurchaseBatchRepositoryInterface
{
    protected function entityClass(): string
    {
        return PurchaseBatch::class;
    }

    public function findById(int $id): ?PurchaseBatch
    {
        $batch = $this->repository()->findByPK($id);

        return $batch instanceof PurchaseBatch ? $batch : null;
    }

    public function findByIdForUpdate(int $id): ?PurchaseBatch
    {
        /** @var Select<PurchaseBatch> $select */
        $select = $this->repository()->select()->where('id', $id)->forUpdate();
        $batch = $select->fetchOne();

        return $batch instanceof PurchaseBatch ? $batch : null;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $warehouseId = null,
        ?int $supplierId = null,
        ?int $buyerId = null,
        ?string $search = null,
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($status, $warehouseId, $supplierId, $buyerId, $search),
            ['id' => 'ASC'],
            $params,
        );
    }

    public function countByNumberPrefix(string $prefix): int
    {
        /** @var Select<PurchaseBatch> $select */
        $select = $this->repository()->select()->where('number', 'LIKE', $prefix . '%');

        return $select->count();
    }

    public function save(PurchaseBatch $batch): void
    {
        $this->persist($batch);
    }

    /**
     * @return Select<PurchaseBatch>
     */
    private function criteriaSelect(
        ?string $status,
        ?int $warehouseId,
        ?int $supplierId,
        ?int $buyerId,
        ?string $search,
    ): Select {
        /** @var Select<PurchaseBatch> $select */
        $select = $this->repository()->select();

        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($warehouseId !== null) {
            $select->andWhere('warehouse_id', $warehouseId);
        }
        if ($supplierId !== null) {
            $select->andWhere('supplier_id', $supplierId);
        }
        if ($buyerId !== null) {
            $select->andWhere('buyer_id', $buyerId);
        }
        if ($search !== null && $search !== '') {
            $select->andWhere(
                static function (QueryBuilder $q) use ($search): void {
                    $q->where('number', 'ILIKE', '%' . $search . '%')
                        ->orWhere('notes', 'ILIKE', '%' . $search . '%');
                },
            );
        }

        return $select;
    }
}
