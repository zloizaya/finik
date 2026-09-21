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

namespace App\Module\SberStatement\Infrastructure\Repository;

use App\Module\SberStatement\Domain\Entity\SberAccount;
use App\Module\SberStatement\Domain\Repository\SberAccountRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleSberAccountRepository extends AbstractCycleRepository implements SberAccountRepositoryInterface
{
    protected function entityClass(): string
    {
        return SberAccount::class;
    }

    public function findById(int $id): ?SberAccount
    {
        $account = $this->repository()->findByPK($id);

        return $account instanceof SberAccount ? $account : null;
    }

    public function findAll(): array
    {
        /** @var list<SberAccount> $accounts */
        $accounts = iterator_to_array($this->repository()->findAll([], ['id' => 'ASC']), false);

        return $accounts;
    }

    public function findActive(): array
    {
        /** @var list<SberAccount> $accounts */
        $accounts = iterator_to_array(
            $this->repository()->findAll(['is_active' => true], ['id' => 'ASC']),
            false,
        );

        return $accounts;
    }

    public function findByAccountNumber(string $accountNumber): ?SberAccount
    {
        $account = $this->repository()->findOne(['account_number' => $accountNumber]);

        return $account instanceof SberAccount ? $account : null;
    }

    public function save(SberAccount $account): void
    {
        $this->persist($account);
    }

    public function delete(SberAccount $account): void
    {
        $this->deleteEntity($account);
    }
}