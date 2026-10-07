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

namespace App\Module\PaymentRequest\Infrastructure\Repository;

use App\Module\PaymentRequest\Domain\Entity\ApprovalRoute;
use App\Module\PaymentRequest\Domain\Repository\ApprovalRouteRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleApprovalRouteRepository extends AbstractCycleRepository implements ApprovalRouteRepositoryInterface
{
    protected function entityClass(): string
    {
        return ApprovalRoute::class;
    }

    public function findById(int $id): ?ApprovalRoute
    {
        $route = $this->repository()->select()->where('id', $id)->fetchOne();

        return $route instanceof ApprovalRoute ? $route : null;
    }

    public function findActive(): array
    {
        /** @var list<ApprovalRoute> $routes */
        $routes = iterator_to_array(
            $this->repository()
                ->select()
                ->where('is_active', true)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $routes;
    }

    public function findAll(): array
    {
        /** @var list<ApprovalRoute> $routes */
        $routes = iterator_to_array(
            $this->repository()->select()->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $routes;
    }

    public function findPage(PaginationParams $params, ?bool $isActive = null): PaginatedResult
    {
        /** @var Select<ApprovalRoute> $select */
        $select = $this->repository()->select();

        if ($isActive !== null) {
            $select->andWhere('is_active', $isActive);
        }

        return $this->paginate($select, ['id' => 'DESC'], $params);
    }

    public function save(ApprovalRoute $route): void
    {
        $this->persist($route);
    }

    public function delete(ApprovalRoute $route): void
    {
        $this->deleteEntity($route);
    }
}