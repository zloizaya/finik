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

namespace App\Module\Transaction\Domain\Repository;

use App\Module\Transaction\Domain\Entity\Transaction;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface TransactionRepositoryInterface
{
    public function findById(int $id): ?Transaction;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findAll(bool $includeDeleted = false): array;

    /**
     * Постраничный срез списка операций. Все фильтры применяются в SQL.
     *
     * @param PaginationParams $params
     * @param int|null $walletId
     * @param string|null $type income|expense
     * @param DateTimeImmutable|null $from
     * @param DateTimeImmutable|null $to
     * @param bool $includeDeleted
     * @param list<int>|null $allowedWalletIds null = без ограничения по кошелькам, [] = ни одного
     * @return PaginatedResult<Transaction>
     */
    public function findPage(
        PaginationParams $params,
        ?int $walletId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        array|null $allowedWalletIds = null,
    ): PaginatedResult;

    public function findWithDeleted(int $id): ?Transaction;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findByWallet(int $walletId, bool $includeDeleted = false): array;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        bool $includeDeleted = false,
    ): array;

    /**
     * @return list<Transaction>
     */
    public function findByCategory(int $categoryId): array;

    /**
     * Транзакции кошелька на дату $asOf (включая саму дату).
     *
     * @return list<Transaction>
     */
    public function findByWalletUpTo(int $walletId, DateTimeImmutable $asOf): array;

    /**
     * Расходы за период (тип expense). Если $categoryId === null — по всем категориям.
     *
     * @return list<Transaction>
     */
    public function findExpensesByPeriod(
        ?int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array;

    /**
     * Возвращает обе записи перевода (исходящую и входящую) по id группы.
     *
     * @return list<Transaction>
     */
    public function findByTransferGroup(int $transferGroupId, bool $includeDeleted = false): array;

    /**
     * Транзакции, связанные с контрагентом из справочника Sber.
     *
     * @return list<Transaction>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * Транзакции, привязанные к счёту (через invoice_payments).
     *
     * @return list<Transaction>
     */
    public function findByInvoice(int $invoiceId): array;

    public function save(Transaction $transaction): void;

    public function delete(Transaction $transaction): void;

    public function restore(Transaction $transaction): void;
}