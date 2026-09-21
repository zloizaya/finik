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

namespace App\Module\Wallet\Application\Service;

use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Exception\WalletHasTransactionsException;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use DateTimeImmutable;

final class WalletService implements WalletServiceInterface
{
    public function __construct(
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    public function create(string $name, string $currency, bool $isActive = true): Wallet
    {
        $wallet = new Wallet($name, $currency, $isActive);
        $this->walletRepository->save($wallet);

        return $wallet;
    }

    public function findById(int $id): ?Wallet
    {
        return $this->walletRepository->findById($id);
    }

    public function findAll(): array
    {
        return $this->walletRepository->findAll();
    }

    public function findActive(): array
    {
        return $this->walletRepository->findActive();
    }

    public function rename(int $id, string $newName): void
    {
        $wallet = $this->getWallet($id);
        $wallet->rename($newName);
        $this->walletRepository->save($wallet);
    }

    public function activate(int $id): void
    {
        $wallet = $this->getWallet($id);
        $wallet->activate();
        $this->walletRepository->save($wallet);
    }

    public function deactivate(int $id): void
    {
        $wallet = $this->getWallet($id);
        $wallet->deactivate();
        $this->walletRepository->save($wallet);
    }

    public function delete(int $id): void
    {
        $wallet = $this->getWallet($id);

        if ($this->transactionRepository->findByWallet($id) !== []) {
            throw WalletHasTransactionsException::forId($id);
        }

        $this->walletRepository->delete($wallet);
    }

    public function getBalance(int $id): int
    {
        $this->getWallet($id);

        return $this->sumTransactions($this->transactionRepository->findByWallet($id));
    }

    public function getBalanceByPeriod(int $id, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $this->getWallet($id);

        return $this->sumTransactions(
            $this->transactionRepository->findByWalletAndPeriod($id, $from, $to),
        );
    }

    private function getWallet(int $id): Wallet
    {
        $wallet = $this->walletRepository->findById($id);

        if ($wallet === null) {
            throw WalletNotFoundException::forId($id);
        }

        return $wallet;
    }

    /**
     * @param list<Transaction> $transactions
     */
    private function sumTransactions(array $transactions): int
    {
        $balance = 0;

        foreach ($transactions as $transaction) {
            $balance += match ($transaction->getType()) {
                Transaction::TYPE_INCOME, Transaction::TYPE_TRANSFER => $transaction->getAmount(),
                Transaction::TYPE_EXPENSE => -1 * $transaction->getAmount(),
                default => 0,
            };
        }

        return $balance;
    }
}