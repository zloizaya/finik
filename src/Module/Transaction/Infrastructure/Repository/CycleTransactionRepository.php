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
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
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
        $transaction = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $transaction instanceof Transaction ? $transaction : null;
    }

    public function findAll(bool $includeDeleted = false): array
    {
        $select = $this->repository()->select();

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select, false);

        return $transactions;
    }

    public function findPage(
        PaginationParams $params,
        ?int $walletId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        array|null $allowedWalletIds = null,
    ): PaginatedResult {
        if ($allowedWalletIds !== null && $allowedWalletIds === []) {
            /** @var PaginatedResult<Transaction> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        /** @var Select<Transaction> $select */
        $select = $this->repository()->select();

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }
        if ($walletId !== null) {
            $select->andWhere('wallet_id', $walletId);
        }
        if ($type !== null) {
            $select->andWhere('type', $type);
        }
        if ($from !== null) {
            $select->andWhere('date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('date', '<=', $to);
        }
        if ($allowedWalletIds !== null) {
            $select->andWhere('wallet_id', 'IN', $allowedWalletIds);
        }

        return $this->paginate($select, ['date' => 'DESC', 'id' => 'DESC'], $params);
    }

    public function findWithDeleted(int $id): ?Transaction
    {
        $transaction = $this->repository()->findByPK($id);

        return $transaction instanceof Transaction ? $transaction : null;
    }

    public function findByWallet(int $walletId, bool $includeDeleted = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('wallet_id', $walletId);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select->fetchAll(), false);

        return $transactions;
    }

    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('date', '>=', $from)
            ->andWhere('date', '<=', $to);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select->fetchAll(), false);

        return $transactions;
    }

    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        bool $includeDeleted = false,
    ): array {
        $select = $this->repository()
            ->select()
            ->where('wallet_id', $walletId)
            ->andWhere('date', '>=', $from)
            ->andWhere('date', '<=', $to);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select->fetchAll(), false);

        return $transactions;
    }

    public function findByWalletUpTo(int $walletId, DateTimeImmutable $asOf): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()
                ->select()
                ->where('wallet_id', $walletId)
                ->andWhere('date', '<=', $asOf)
                ->andWhere('deleted_at', null)
                ->fetchAll(),
            false,
        );

        return $transactions;
    }

    public function findByCategory(int $categoryId): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()
                ->select()
                ->where('category_id', $categoryId)
                ->andWhere('deleted_at', null)
                ->fetchAll(),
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
            ->andWhere('date', '<=', $to)
            ->andWhere('deleted_at', null);

        if ($categoryId !== null) {
            $select->andWhere('category_id', $categoryId);
        }

        /** @var list<Transaction> $transactions */
        $transactions = $select->fetchAll();

        return $transactions;
    }

    public function findByTransferGroup(int $transferGroupId, bool $includeDeleted = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('transfer_group_id', $transferGroupId);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select->fetchAll(), false);

        return $transactions;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        $transactions = $this->repository()
            ->select()
            ->where('counterparty_id', $counterpartyId)
            ->andWhere('deleted_at', null)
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
            $this->repository()
                ->select()
                ->where('id', 'in', $ids)
                ->andWhere('deleted_at', null)
                ->fetchAll(),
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
        $transaction->markDeleted();
        $this->persist($transaction);
    }

    public function restore(Transaction $transaction): void
    {
        $transaction->restore();
        $this->persist($transaction);
    }
}