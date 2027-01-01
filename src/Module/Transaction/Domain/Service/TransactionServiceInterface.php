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
use App\Module\Transaction\Domain\ValueObject\TransactionAnalytics;
use App\Module\Transaction\Domain\ValueObject\TransactionOrigin;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface TransactionServiceInterface
{
    public function findById(int $id): ?Transaction;

    /**
     * Возвращает транзакцию, включая мягко удалённые.
     */
    public function findWithDeleted(int $id): ?Transaction;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findAll(bool $includeDeleted = false): array;

    /**
     * @param PaginationParams $params
     * @param int|null $walletId
     * @param string|null $type income|expense
     * @param DateTimeImmutable|null $from
     * @param DateTimeImmutable|null $to
     * @param int|null $projectId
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
        ?int $projectId = null,
        bool $includeDeleted = false,
        array|null $allowedWalletIds = null,
        array|null $legalEntityFilter = null,
        ?int $departmentId = null,
        ?int $amountFrom = null,
        ?int $amountTo = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?int $employeeId = null,
    ): PaginatedResult;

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

    public function createIncome(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?int $counterpartyId = null,
        bool $vatIncluded = true,
        ?int $projectId = null,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
        ?TransactionOrigin $origin = null,
        ?int $contactId = null,
    ): Transaction;

    public function createExpense(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?int $counterpartyId = null,
        bool $vatIncluded = true,
        ?int $projectId = null,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
        ?TransactionOrigin $origin = null,
        ?int $contactId = null,
    ): Transaction;

    /**
     * Перевод между кошельками (двойная запись: расход на одном, доход на другом).
     *
     * @return list<Transaction> Исходящая и входящая записи (order: [outgoing, incoming]).
     */
    /**
     * Перевод между кошельками. Для кошельков в разных валютах обязательны
     * `toAmount` (сумма в валюте получателя) и `rate` (минорные единицы валюты
     * получателя на 1 major-единицу валюты отправителя).
     */
    public function transfer(
        int $fromWalletId,
        int $toWalletId,
        int $amount,
        DateTimeImmutable $date,
        ?string $description = null,
        ?int $toAmount = null,
        ?int $rate = null,
        ?TransactionOrigin $origin = null,
    ): array;

    /**
     * Обновляет не-переводную транзакцию: сумму, дату, описание, ставку НДС и признак
     * «НДС включён в сумму». При изменении суммы/ставки/признака сумма НДС
     * пересчитывается автоматически.
     */
    public function update(
        int $id,
        ?int $amount = null,
        ?DateTimeImmutable $date = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?bool $vatIncluded = null,
        ?int $projectId = null,
        bool $replaceProject = false,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
    ): void;

    public function changeCategory(int $id, ?int $categoryId): void;

    /**
     * Удаляет транзакцию (перевод — обе записи группы, мягкое удаление).
     */
    public function delete(int $id): void;

    /**
     * Восстанавливает мягко удалённую транзакцию (перевод — обе записи группы).
     */
    public function restore(int $id): void;
}