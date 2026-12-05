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

use App\Module\Crm\Domain\Entity\AmoEntityMapping;
use App\Module\Crm\Domain\Repository\AmoEntityMappingRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleAmoEntityMappingRepository extends AbstractCycleRepository implements AmoEntityMappingRepositoryInterface
{
    protected function entityClass(): string
    {
        return AmoEntityMapping::class;
    }

    public function findByAmo(string $accountId, string $amoType, string $amoId): ?AmoEntityMapping
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_entity_type', $amoType)
            ->where('amo_entity_id', $amoId)
            ->fetchOne();

        return $entity instanceof AmoEntityMapping ? $entity : null;
    }

    public function findByFinik(string $accountId, string $finikType, int $finikId): ?AmoEntityMapping
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('finik_entity_type', $finikType)
            ->where('finik_entity_id', $finikId)
            ->fetchOne();

        return $entity instanceof AmoEntityMapping ? $entity : null;
    }

    public function countByAmoType(string $accountId, string $amoType): int
    {
        return $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_entity_type', $amoType)
            ->count();
    }

    public function save(AmoEntityMapping $mapping): void
    {
        $this->persist($mapping);
    }

    public function delete(AmoEntityMapping $mapping): void
    {
        $this->deleteEntity($mapping);
    }
}
