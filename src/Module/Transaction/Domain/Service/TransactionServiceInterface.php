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

namespace App\Module\Transaction\Domain\Service;

use App\Module\Transaction\Domain\Entity\Transaction;
use DateTimeImmutable;

interface TransactionServiceInterface
{
    public function findById(int $id): ?Transaction;

    /**
     * @return list<Transaction>
     */
    public function findAll(): array;

    /**
     * @return list<Transaction>
     */
    public function findByWallet(int $walletId): array;

    /**
     * @return list<Transaction>
     */
    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * @return list<Transaction>
     */
    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array;

    public function createIncome(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?string $counterparty = null,
        ?int $sberCorrespondentId = null,
    ): Transaction;

    public function createExpense(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?string $counterparty = null,
        ?int $sberCorrespondentId = null,
    ): Transaction;

    /**
     * Перевод между кошельками (двойная запись: расход на одном, доход на другом).
     *
     * @return list<Transaction> Исходящая и входящая записи (order: [outgoing, incoming]).
     */
    public function transfer(
        int $fromWalletId,
        int $toWalletId,
        int $amount,
        DateTimeImmutable $date,
        ?string $description = null,
    ): array;

    /**
     * Обновляет не-переводную транзакцию: сумму, дату, описание, ставку НДС.
     */
    public function update(
        int $id,
        ?int $amount = null,
        ?DateTimeImmutable $date = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?string $counterparty = null,
    ): void;

    public function changeCategory(int $id, ?int $categoryId): void;

    /**
     * Удаляет транзакцию (перевод — обе записи группы).
     */
    public function delete(int $id): void;
}