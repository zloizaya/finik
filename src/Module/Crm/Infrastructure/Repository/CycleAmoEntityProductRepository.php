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

use App\Module\Crm\Domain\Entity\AmoEntityProduct;
use App\Module\Crm\Domain\Repository\AmoEntityProductRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleAmoEntityProductRepository extends AbstractCycleRepository implements AmoEntityProductRepositoryInterface
{
    protected function entityClass(): string
    {
        return AmoEntityProduct::class;
    }

    public function find(string $accountId, string $entityType, string $entityId, string $productId): ?AmoEntityProduct
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_entity_type', $entityType)
            ->where('amo_entity_id', $entityId)
            ->where('amo_product_id', $productId)
            ->fetchOne();

        return $entity instanceof AmoEntityProduct ? $entity : null;
    }

    public function findAll(string $accountId, ?string $entityType = null): array
    {
        $select = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->orderBy('id', 'ASC');

        if ($entityType !== null) {
            $select->where('amo_entity_type', $entityType);
        }

        /** @var list<AmoEntityProduct> $entities */
        $entities = iterator_to_array($select->fetchAll(), false);

        return $entities;
    }

    public function save(AmoEntityProduct $link): void
    {
        $this->persist($link);
    }
}
