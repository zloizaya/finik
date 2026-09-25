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

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Exception\WalletHasTransactionsException;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

final class WalletService implements WalletServiceInterface
{
    private const ENTITY_TYPE = 'wallet';

    public function __construct(
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly AuditServiceInterface $auditService,
    ) {
    }

    public function create(string $name, string $currency, bool $isActive = true): Wallet
    {
        $wallet = new Wallet($name, $currency, $isActive);
        $this->walletRepository->save($wallet);

        $this->auditService->log(self::ENTITY_TYPE, (string) $wallet->getId(), AuditAction::Create);

        return $wallet;
    }

    public function findById(int $id): ?Wallet
    {
        return $this->walletRepository->findById($id);
    }

    public function findAll(bool $includeDeleted = false): array
    {
        return $this->walletRepository->findAll($includeDeleted);
    }

    public function findPage(
        PaginationParams $params,
        bool $includeDeleted = false,
        ?array $allowedIds = null,
    ): PaginatedResult {
        return $this->walletRepository->findPage($params, $includeDeleted, $allowedIds);
    }

    public function findActive(): array
    {
        return $this->walletRepository->findActive();
    }

    public function rename(int $id, string $newName): void
    {
        $wallet = $this->getWallet($id);
        $before = $this->snapshot($wallet);
        $wallet->rename($newName);
        $this->walletRepository->save($wallet);
        $this->auditUpdateWithDiff($wallet, $before);
    }

    public function activate(int $id): void
    {
        $wallet = $this->getWallet($id);
        $before = $this->snapshot($wallet);
        $wallet->activate();
        $this->walletRepository->save($wallet);
        $this->auditUpdateWithDiff($wallet, $before);
    }

    public function deactivate(int $id): void
    {
        $wallet = $this->getWallet($id);
        $before = $this->snapshot($wallet);
        $wallet->deactivate();
        $this->walletRepository->save($wallet);
        $this->auditUpdateWithDiff($wallet, $before);
    }

    public function delete(int $id): void
    {
        $wallet = $this->getWallet($id);

        if ($this->transactionRepository->findByWallet($id) !== []) {
            throw WalletHasTransactionsException::forId($id);
        }

        $this->walletRepository->delete($wallet);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function restore(int $id): void
    {
        $wallet = $this->walletRepository->findWithDeleted($id);

        if ($wallet === null) {
            throw WalletNotFoundException::forId($id);
        }

        $this->walletRepository->restore($wallet);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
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
     * @return array<string, mixed>
     */
    private function snapshot(Wallet $wallet): array
    {
        return [
            'name' => $wallet->getName(),
            'currency' => $wallet->getCurrency(),
            'isActive' => $wallet->isActive(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(Wallet $wallet, array $before): void
    {
        $after = $this->snapshot($wallet);
        $changes = $this->auditService->diff($before, $after);

        if ($changes === []) {
            return;
        }

        $this->auditService->log(self::ENTITY_TYPE, (string) $wallet->getId(), AuditAction::Update, null, $changes);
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