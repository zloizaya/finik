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

namespace App\Module\Transaction\Application\Service;

use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Exception\TransactionCategoryMismatchException;
use App\Module\Transaction\Domain\Exception\TransactionInvalidAmountException;
use App\Module\Transaction\Domain\Exception\TransactionNotFoundException;
use App\Module\Transaction\Domain\Exception\TransactionTransferToSameWalletException;
use App\Module\Transaction\Domain\Exception\TransactionUpdateNotAllowedException;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Domain\Money\Money;
use DateTimeImmutable;

final class TransactionService implements TransactionServiceInterface
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
    ) {
    }

    public function findById(int $id): ?Transaction
    {
        return $this->transactionRepository->findById($id);
    }

    public function findAll(): array
    {
        return $this->transactionRepository->findAll();
    }

    public function findByWallet(int $walletId): array
    {
        return $this->transactionRepository->findByWallet($walletId);
    }

    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->transactionRepository->findByPeriod($from, $to);
    }

    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        return $this->transactionRepository->findByWalletAndPeriod($walletId, $from, $to);
    }

    public function createIncome(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?string $counterparty = null,
        ?int $sberCorrespondentId = null,
    ): Transaction {
        return $this->create(
            Transaction::TYPE_INCOME,
            $walletId,
            $amount,
            $date,
            $categoryId,
            $description,
            $vatRate,
            $counterparty,
            $sberCorrespondentId,
        );
    }

    public function createExpense(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?string $counterparty = null,
        ?int $sberCorrespondentId = null,
    ): Transaction {
        return $this->create(
            Transaction::TYPE_EXPENSE,
            $walletId,
            $amount,
            $date,
            $categoryId,
            $description,
            $vatRate,
            $counterparty,
            $sberCorrespondentId,
        );
    }

    public function transfer(
        int $fromWalletId,
        int $toWalletId,
        int $amount,
        DateTimeImmutable $date,
        ?string $description = null,
    ): array {
        $money = Money::fromKopecks($amount);

        $this->assertPositiveAmount($money);
        $fromWallet = $this->getWallet($fromWalletId);
        $toWallet = $this->getWallet($toWalletId);

        if ($fromWalletId === $toWalletId) {
            throw TransactionTransferToSameWalletException::create($fromWalletId);
        }

        $outgoing = new Transaction(
            Transaction::TYPE_TRANSFER,
            $money->negate()->toKopecks(),
            $date,
            $fromWallet,
            null,
            $description,
        );
        $this->transactionRepository->save($outgoing);

        $transferGroupId = $outgoing->getId();
        if ($transferGroupId === null) {
            throw new \RuntimeException('Failed to persist outgoing transfer record.');
        }

        $outgoing->setTransferGroupId($transferGroupId);
        $this->transactionRepository->save($outgoing);

        $incoming = new Transaction(
            Transaction::TYPE_TRANSFER,
            $money->toKopecks(),
            $date,
            $toWallet,
            null,
            $description,
        );
        $incoming->setTransferGroupId($transferGroupId);
        $this->transactionRepository->save($incoming);

        return [$outgoing, $incoming];
    }

    public function update(
        int $id,
        ?int $amount = null,
        ?DateTimeImmutable $date = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?string $counterparty = null,
    ): void {
        $transaction = $this->getTransaction($id);

        $this->assertNotTransfer($transaction);

        if ($amount !== null) {
            $money = Money::fromKopecks($amount);
            $this->assertPositiveAmount($money);
            $transaction->setAmount($money->toKopecks());
        }

        if ($date !== null) {
            $transaction->setDate($date);
        }

        if ($description !== null) {
            $transaction->setDescription($description);
        }

        if ($vatRate !== null) {
            $transaction->setVatRate($vatRate);
        }

        if ($counterparty !== null) {
            $transaction->setCounterparty($counterparty);
        }

        $this->transactionRepository->save($transaction);
    }

    public function changeCategory(int $id, ?int $categoryId): void
    {
        $transaction = $this->getTransaction($id);

        $this->assertNotTransfer($transaction);

        $category = $categoryId === null
            ? null
            : $this->getCategoryOfType($transaction->getType(), $categoryId);

        $transaction->changeCategory($category);
        $this->transactionRepository->save($transaction);
    }

    public function delete(int $id): void
    {
        $transaction = $this->getTransaction($id);

        $transferGroupId = $transaction->getTransferGroupId();

        if ($transferGroupId !== null) {
            foreach ($this->transactionRepository->findByTransferGroup(
                $transferGroupId,
            ) as $groupTransaction) {
                $this->transactionRepository->delete($groupTransaction);
            }

            return;
        }

        $this->transactionRepository->delete($transaction);
    }

    private function create(
        string $type,
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId,
        ?string $description,
        ?int $vatRate,
        ?string $counterparty,
        ?int $sberCorrespondentId,
    ): Transaction {
        $money = Money::fromKopecks($amount);

        $this->assertPositiveAmount($money);
        $wallet = $this->getWallet($walletId);
        $category = $categoryId === null ? null : $this->getCategoryOfType($type, $categoryId);

        $transaction = new Transaction(
            $type,
            $money->toKopecks(),
            $date,
            $wallet,
            $category,
            $description,
            $vatRate,
            $counterparty,
            $sberCorrespondentId,
        );
        $this->transactionRepository->save($transaction);

        return $transaction;
    }

    private function getTransaction(int $id): Transaction
    {
        $transaction = $this->transactionRepository->findById($id);

        if ($transaction === null) {
            throw TransactionNotFoundException::forId($id);
        }

        return $transaction;
    }

    private function getWallet(int $id): Wallet
    {
        $wallet = $this->walletRepository->findById($id);

        if ($wallet === null) {
            throw WalletNotFoundException::forId($id);
        }

        return $wallet;
    }

    private function getCategoryOfType(string $transactionType, int $categoryId): Category
    {
        $category = $this->getCategory($categoryId);

        if ($category->getType() !== $transactionType) {
            throw TransactionCategoryMismatchException::create(
                $transactionType,
                $category->getType(),
            );
        }

        return $category;
    }

    private function getCategory(int $id): Category
    {
        $category = $this->categoryRepository->findById($id);

        if ($category === null) {
            throw CategoryNotFoundException::forId($id);
        }

        return $category;
    }

    private function assertPositiveAmount(Money $money): void
    {
        if (!$money->isPositive()) {
            throw TransactionInvalidAmountException::create($money->toKopecks());
        }
    }

    private function assertNotTransfer(Transaction $transaction): void
    {
        if ($transaction->getType() === Transaction::TYPE_TRANSFER) {
            throw TransactionUpdateNotAllowedException::create((int) $transaction->getId());
        }
    }
}