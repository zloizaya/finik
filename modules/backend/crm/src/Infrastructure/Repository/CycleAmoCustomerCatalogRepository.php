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

use App\Module\Crm\Domain\Entity\AmoCatalog;
use App\Module\Crm\Domain\Entity\AmoCustomer;
use App\Module\Crm\Domain\Repository\AmoCustomerCatalogRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleAmoCustomerCatalogRepository extends AbstractCycleRepository implements AmoCustomerCatalogRepositoryInterface
{
    protected function entityClass(): string
    {
        return AmoCustomer::class;
    }

    public function findCustomer(string $accountId, string $amoCustomerId): ?AmoCustomer
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_customer_id', $amoCustomerId)
            ->fetchOne();

        return $entity instanceof AmoCustomer ? $entity : null;
    }

    public function findCatalog(string $accountId, string $amoCatalogId): ?AmoCatalog
    {
        $entity = $this->repositoryFor(AmoCatalog::class)
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_catalog_id', $amoCatalogId)
            ->fetchOne();

        return $entity instanceof AmoCatalog ? $entity : null;
    }

    public function saveCustomer(AmoCustomer $customer): void
    {
        $this->persist($customer);
    }

    public function saveCatalog(AmoCatalog $catalog): void
    {
        $this->persist($catalog);
    }
}
