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

use App\Module\Inventory\Domain\Entity\PurchaseRequest;
use App\Module\Inventory\Domain\Enum\PurchaseRequestStatus;
use App\Module\Inventory\Domain\Repository\PurchaseRequestRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;

use function iterator_to_array;

final class CyclePurchaseRequestRepository extends AbstractCycleRepository implements PurchaseRequestRepositoryInterface
{
    protected function entityClass(): string
    {
        return PurchaseRequest::class;
    }

    public function findById(int $id): ?PurchaseRequest
    {
        $request = $this->repository()->findByPK($id);

        return $request instanceof PurchaseRequest ? $request : null;
    }

    public function findByIdForUpdate(int $id): ?PurchaseRequest
    {
        /** @var Select<PurchaseRequest> $select */
        $select = $this->repository()->select()->where('id', $id)->forUpdate();
        $request = $select->fetchOne();

        return $request instanceof PurchaseRequest ? $request : null;
    }

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var Select<PurchaseRequest> $select */
        $select = $this->repository()->select()->where('id', 'IN', $ids)->orderBy('id', 'ASC');

        /** @var list<PurchaseRequest> $requests */
        $requests = iterator_to_array($select->fetchAll(), false);

        return $requests;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?bool $mine = null,
        int $currentUserId = 0,
        ?string $search = null,
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($status, $mine, $currentUserId, $search),
            ['id' => 'ASC'],
            $params,
        );
    }

    public function findApprovalQueue(PaginationParams $params, int $currentUserId): PaginatedResult
    {
        /** @var Select<PurchaseRequest> $select */
        $select = $this->repository()
            ->select()
            ->where('status', PurchaseRequestStatus::NEW->value)
            ->andWhere('requested_by_user_id', '!=', $currentUserId);

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function countByNumberPrefix(string $prefix): int
    {
        /** @var Select<PurchaseRequest> $select */
        $select = $this->repository()->select()->where('number', 'LIKE', $prefix . '%');

        return $select->count();
    }

    public function existsByNumber(string $number): bool
    {
        /** @var Select<PurchaseRequest> $select */
        $select = $this->repository()->select()->where('number', $number);

        return $select->count() > 0;
    }

    public function save(PurchaseRequest $request): void
    {
        $this->persist($request);
    }

    public function delete(PurchaseRequest $request): void
    {
        $this->deleteEntity($request);
    }

    /**
     * @return Select<PurchaseRequest>
     */
    private function criteriaSelect(
        ?string $status,
        ?bool $mine,
        int $currentUserId,
        ?string $search,
    ): Select {
        /** @var Select<PurchaseRequest> $select */
        $select = $this->repository()->select();

        if ($status !== null) {
            $select->andWhere('status', $status);
        }

        if ($mine === true) {
            $select->andWhere('requested_by_user_id', $currentUserId);
        }

        if ($search !== null && $search !== '') {
            $select->andWhere(
                static function (QueryBuilder $q) use ($search): void {
                    $q->where('number', 'ILIKE', '%' . $search . '%')
                        ->orWhere('justification', 'ILIKE', '%' . $search . '%');
                },
            );
        }

        return $select;
    }
}
