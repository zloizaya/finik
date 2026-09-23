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

namespace App\Module\Bank\Infrastructure\Repository;

use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleBankConnectionRepository extends AbstractCycleRepository implements BankConnectionRepositoryInterface
{
    protected function entityClass(): string
    {
        return BankConnection::class;
    }

    public function findById(int $id): ?BankConnection
    {
        $connection = $this->repository()->findByPK($id);

        return $connection instanceof BankConnection ? $connection : null;
    }

    public function findAll(): array
    {
        /** @var list<BankConnection> $connections */
        $connections = iterator_to_array($this->repository()->findAll([], ['id' => 'ASC']), false);

        return $connections;
    }

    public function findActive(): array
    {
        /** @var list<BankConnection> $connections */
        $connections = iterator_to_array(
            $this->repository()->findAll(['is_active' => true], ['id' => 'ASC']),
            false,
        );

        return $connections;
    }

    public function findByProviderCodeAndAccountNumber(
        string $providerCode,
        string $accountNumber,
    ): ?BankConnection {
        $connection = $this->repository()->findOne([
            'provider_code' => $providerCode,
            'external_account_number' => $accountNumber,
        ]);

        return $connection instanceof BankConnection ? $connection : null;
    }

    public function save(BankConnection $connection): void
    {
        $this->persist($connection);
    }

    public function delete(BankConnection $connection): void
    {
        $this->deleteEntity($connection);
    }
}