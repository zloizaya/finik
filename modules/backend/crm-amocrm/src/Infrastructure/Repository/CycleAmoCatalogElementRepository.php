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

use App\Module\Crm\Domain\Entity\AmoCatalogElement;
use App\Module\Crm\Domain\Repository\AmoCatalogElementRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleAmoCatalogElementRepository extends AbstractCycleRepository implements AmoCatalogElementRepositoryInterface
{
    protected function entityClass(): string
    {
        return AmoCatalogElement::class;
    }

    public function find(string $accountId, int $catalogId, string $elementId): ?AmoCatalogElement
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_catalog_id', $catalogId)
            ->where('amo_element_id', $elementId)
            ->fetchOne();

        return $entity instanceof AmoCatalogElement ? $entity : null;
    }

    public function findByAmoElementId(string $accountId, string $elementId): ?AmoCatalogElement
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_element_id', $elementId)
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $entity instanceof AmoCatalogElement ? $entity : null;
    }

    public function save(AmoCatalogElement $element): void
    {
        $this->persist($element);
    }
}
