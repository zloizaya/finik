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

use App\Module\Crm\Domain\Entity\CrmUserMapping;
use App\Module\Crm\Domain\Repository\CrmUserMappingRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleCrmUserMappingRepository extends AbstractCycleRepository implements CrmUserMappingRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmUserMapping::class;
    }

    public function findByAccount(string $accountId): array
    {
        /** @var list<CrmUserMapping> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('account_id', $accountId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findByAmoUser(string $accountId, int $amoUserId): ?CrmUserMapping
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_user_id', $amoUserId)
            ->fetchOne();

        return $entity instanceof CrmUserMapping ? $entity : null;
    }

    public function findMappedFinikUserId(string $accountId, int $amoUserId): ?int
    {
        return $this->findByAmoUser($accountId, $amoUserId)?->getFinikUserId();
    }

    public function save(CrmUserMapping $mapping): void
    {
        $this->persist($mapping);
    }

    public function delete(CrmUserMapping $mapping): void
    {
        $this->deleteEntity($mapping);
    }
}
