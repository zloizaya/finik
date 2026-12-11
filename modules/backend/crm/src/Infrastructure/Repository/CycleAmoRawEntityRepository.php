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

namespace App\Module\Crm\Infrastructure\Repository;

use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Module\Crm\Domain\Repository\AmoRawEntityRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleAmoRawEntityRepository extends AbstractCycleRepository implements AmoRawEntityRepositoryInterface
{
    protected function entityClass(): string
    {
        return AmoRawEntity::class;
    }

    public function findByKey(string $accountId, string $entityType, string $amoId): ?AmoRawEntity
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('entity_type', $entityType)
            ->where('amo_id', $amoId)
            ->fetchOne();

        return $entity instanceof AmoRawEntity ? $entity : null;
    }

    public function findByKeys(string $accountId, string $entityType, array $amoIds): array
    {
        if ($amoIds === []) {
            return [];
        }

        /** @var list<AmoRawEntity> $entities */
        $entities = iterator_to_array(
            $this->repository()
                ->select()
                ->where('account_id', $accountId)
                ->where('entity_type', $entityType)
                ->where('amo_id', 'in', $amoIds)
                ->fetchAll(),
            false,
        );

        $result = [];
        foreach ($entities as $entity) {
            $result[$entity->getAmoId()] = $entity;
        }

        return $result;
    }

    public function findByType(string $accountId, string $entityType, int $limit = 0): array
    {
        $select = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('entity_type', $entityType)
            ->orderBy('id', 'ASC');

        if ($limit > 0) {
            $select->limit($limit);
        }

        /** @var list<AmoRawEntity> $entities */
        $entities = iterator_to_array($select->fetchAll(), false);

        return $entities;
    }

    public function countByType(string $accountId, string $entityType): int
    {
        return $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('entity_type', $entityType)
            ->count();
    }

    public function save(AmoRawEntity $entity): void
    {
        $this->persist($entity);
    }

    public function saveAll(array $entities): void
    {
        $this->persistAll($entities);
    }
}
