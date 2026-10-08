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

namespace App\Module\LegalEntity\Infrastructure\Repository;

use App\Module\LegalEntity\Domain\Entity\UserLegalEntityAccess;
use App\Module\LegalEntity\Domain\Repository\LegalEntityAccessRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleLegalEntityAccessRepository extends AbstractCycleRepository implements LegalEntityAccessRepositoryInterface
{
    protected function entityClass(): string
    {
        return UserLegalEntityAccess::class;
    }

    public function findByUser(int $userId): array
    {
        /** @var list<UserLegalEntityAccess> $accesses */
        $accesses = iterator_to_array(
            $this->repository()->findAll(['userId' => $userId], ['id' => 'ASC']),
            false,
        );

        return $accesses;
    }

    public function findByUserAndEntity(int $userId, int $legalEntityId): ?UserLegalEntityAccess
    {
        $access = $this->repository()
            ->findOne(['userId' => $userId, 'legalEntityId' => $legalEntityId]);

        return $access instanceof UserLegalEntityAccess ? $access : null;
    }

    public function findEntityIdsByUser(int $userId): array
    {
        /** @var list<UserLegalEntityAccess> $accesses */
        $accesses = iterator_to_array(
            $this->repository()->findAll(['userId' => $userId], ['legalEntityId' => 'ASC']),
            false,
        );

        $ids = [];
        foreach ($accesses as $access) {
            $ids[] = $access->getLegalEntityId();
        }

        return array_values(array_unique($ids));
    }

    public function findByEntity(int $legalEntityId): array
    {
        /** @var list<UserLegalEntityAccess> $accesses */
        $accesses = iterator_to_array(
            $this->repository()->findAll(['legalEntityId' => $legalEntityId], ['id' => 'ASC']),
            false,
        );

        return $accesses;
    }

    public function save(UserLegalEntityAccess $access): void
    {
        $this->persist($access);
    }

    public function delete(UserLegalEntityAccess $access): void
    {
        $this->deleteEntity($access);
    }
}
