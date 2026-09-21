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

namespace App\Module\Rbac\Infrastructure\Repository;

use App\Module\Rbac\Domain\Entity\RoleObjectScope;
use App\Module\Rbac\Domain\Repository\RoleObjectScopeRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleRoleObjectScopeRepository extends AbstractCycleRepository implements RoleObjectScopeRepositoryInterface
{
    protected function entityClass(): string
    {
        return RoleObjectScope::class;
    }

    public function findResourceIds(string $role, string $resourceType): array
    {
        /** @var list<RoleObjectScope> $scopes */
        $scopes = iterator_to_array(
            $this->repository()->select()
                ->where('role', $role)
                ->andWhere('resource_type', $resourceType)
                ->fetchAll(),
            false,
        );

        return array_map(
            static fn(RoleObjectScope $scope): int => $scope->getResourceId(),
            $scopes,
        );
    }

    public function replaceForRole(string $role, string $resourceType, array $resourceIds): void
    {
        $existing = iterator_to_array(
            $this->repository()->select()
                ->where('role', $role)
                ->andWhere('resource_type', $resourceType)
                ->fetchAll(),
            false,
        );

        foreach ($existing as $scope) {
            if ($scope instanceof RoleObjectScope) {
                $this->deleteEntity($scope);
            }
        }

        foreach ($resourceIds as $resourceId) {
            $this->persist(new RoleObjectScope($role, $resourceType, $resourceId));
        }
    }

    public function deleteByRole(string $role): void
    {
        $existing = iterator_to_array(
            $this->repository()->select()->where('role', $role)->fetchAll(),
            false,
        );

        foreach ($existing as $scope) {
            if ($scope instanceof RoleObjectScope) {
                $this->deleteEntity($scope);
            }
        }
    }
}