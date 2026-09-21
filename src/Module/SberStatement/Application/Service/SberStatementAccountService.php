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

namespace App\Module\SberStatement\Application\Service;

use App\Module\SberStatement\Domain\Entity\SberAccount;
use App\Module\SberStatement\Domain\Exception\SberAccountNotFoundException;
use App\Module\SberStatement\Domain\Repository\SberAccountRepositoryInterface;
use App\Module\SberStatement\Domain\Service\SberStatementAccountServiceInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;

final class SberStatementAccountService implements SberStatementAccountServiceInterface
{
    public function __construct(
        private readonly SberAccountRepositoryInterface $accountRepository,
        private readonly WalletRepositoryInterface $walletRepository,
    ) {
    }

    public function findById(int $id): ?SberAccount
    {
        return $this->accountRepository->findById($id);
    }

    public function findAll(): array
    {
        return $this->accountRepository->findAll();
    }

    public function create(
        int $walletId,
        string $accountNumber,
        ?string $bankName = null,
        bool $isActive = true,
    ): SberAccount {
        $wallet = $this->walletRepository->findById($walletId);
        if ($wallet === null) {
            throw SberAccountNotFoundException::forWallet($walletId);
        }

        $account = new SberAccount($wallet, $accountNumber, $bankName, $isActive);
        $this->accountRepository->save($account);

        return $account;
    }

    public function delete(int $id): void
    {
        $account = $this->accountRepository->findById($id);
        if ($account === null) {
            throw SberAccountNotFoundException::forId($id);
        }

        $this->accountRepository->delete($account);
    }
}