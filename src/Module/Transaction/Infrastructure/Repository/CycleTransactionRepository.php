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

namespace App\Module\Transaction\Infrastructure\Repository;

use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

final class CycleTransactionRepository extends AbstractCycleRepository implements TransactionRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly InvoicePaymentRepositoryInterface $invoicePayments,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return Transaction::class;
    }

    public function findById(int $id): ?Transaction
    {
        $transaction = $this->repository()->findByPK($id);

        return $transaction instanceof Transaction ? $transaction : null;
    }

    public function findAll(): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($this->repository()->findAll(), false);

        return $transactions;
    }

    public function findByWallet(int $walletId): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()->findAll(['wallet_id' => $walletId]),
            false,
        );

        return $transactions;
    }

    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = $this->repository()
            ->select()
            ->where('date', '>=', $from)
            ->andWhere('date', '<=', $to)
            ->fetchAll();

        return $transactions;
    }

    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        /** @var list<Transaction> $transactions */
        $transactions = $this->repository()
            ->select()
            ->where('wallet_id', $walletId)
            ->andWhere('date', '>=', $from)
            ->andWhere('date', '<=', $to)
            ->fetchAll();

        return $transactions;
    }

    public function findByWalletUpTo(int $walletId, DateTimeImmutable $asOf): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = $this->repository()
            ->select()
            ->where('wallet_id', $walletId)
            ->andWhere('date', '<=', $asOf)
            ->fetchAll();

        return $transactions;
    }

    public function findByCategory(int $categoryId): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()->findAll(['category_id' => $categoryId]),
            false,
        );

        return $transactions;
    }

    public function findExpensesByPeriod(
        ?int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $select = $this->repository()
            ->select()
            ->where('type', Transaction::TYPE_EXPENSE)
            ->andWhere('date', '>=', $from)
            ->andWhere('date', '<=', $to);

        if ($categoryId !== null) {
            $select->andWhere('category_id', $categoryId);
        }

        /** @var list<Transaction> $transactions */
        $transactions = $select->fetchAll();

        return $transactions;
    }

    public function findByTransferGroup(int $transferGroupId): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()->findAll(['transfer_group_id' => $transferGroupId]),
            false,
        );

        return $transactions;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        $transactions = $this->repository()
            ->select()
            ->where('counterparty_id', $counterpartyId)
            ->orderBy(['date' => 'ASC'])
            ->fetchAll();

        /** @var list<Transaction> $transactions */
        return $transactions;
    }

    public function findByInvoice(int $invoiceId): array
    {
        $ids = $this->invoicePayments->findTransactionIdsByInvoice($invoiceId);
        if ($ids === []) {
            return [];
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()->select()->where('id', 'in', $ids)->fetchAll(),
            false,
        );

        return $transactions;
    }

    public function save(Transaction $transaction): void
    {
        $this->persist($transaction);
    }

    public function delete(Transaction $transaction): void
    {
        $this->deleteEntity($transaction);
    }
}