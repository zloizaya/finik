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

namespace App\Module\Invoice\Domain\Service;

use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Entity\InvoicePayment;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface InvoiceServiceInterface
{
    public function findById(int $id): ?Invoice;

    /**
     * @return list<Invoice>
     */
    public function findAll(
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        bool $overdue = false,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        ?int $departmentId = null,
    ): array;

    /**
     * Постраничный счёт с теми же фильтрами, что и findAll().
     *
     * @param PaginationParams $params
     * @param list<int>|null $allowedProjectIds
     * @return PaginatedResult<Invoice>
     */
    public function findPage(
        PaginationParams $params,
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        bool $overdue = false,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
        ?string $q = null,
        array $counterpartyIds = [],
        array $contactIds = [],
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult;

    /**
     * @return list<Invoice>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * @return list<Invoice>
     */
    public function findByContract(int $contractId): array;

    public function create(
        string $number,
        ?int $counterpartyId,
        string $kind,
        DateTimeImmutable $issuedAt,
        int $amount,
        ?DateTimeImmutable $dueAt = null,
        ?int $contractId = null,
        string $currency = 'RUB',
        ?string $description = null,
        ?int $projectId = null,
        ?int $legalEntityId = null,
        ?int $departmentId = null,
        ?int $dealId = null,
        ?int $contactId = null,
        int $discountPercent = 0,
        ?int $legalEntityRequisiteId = null,
        ?int $counterpartyRequisiteId = null,
    ): Invoice;

    /**
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): Invoice;

    public function send(int $id): Invoice;

    public function cancel(int $id): Invoice;

    /**
     * Регистрирует платёж по счёту: создаёт Transaction (income для receivable,
     * expense для payable) или связывает существующую по $transactionId.
     */
    public function registerPayment(
        int $invoiceId,
        int $amount,
        DateTimeImmutable $date,
        int $walletId,
        ?int $transactionId = null,
        ?string $method = null,
        ?string $source = null,
    ): InvoicePayment;

    /**
     * Платежи по счёту.
     *
     * @return list<InvoicePayment>
     */
    public function getPayments(int $invoiceId): array;

    public function getOutstanding(int $invoiceId): int;

    /**
     * Пометка просроченных счетов (dueAt < today, статус sent/partially_paid/overdue).
     *
     * @return int Количество помеченных
     */
    public function overdueDetection(DateTimeImmutable $asOf): int;

    /**
     * Отвязать платежи по счёту от удалённой операции: сумма оплаты
     * возвращается в остаток счёта, статус пересчитывается.
     *
     * Вызывается модулем Transaction через событие `transaction.deleted`
     * (счёт с платежами удалить нельзя, иначе оплата «залипала» бы навсегда).
     */
    public function detachPaymentsByTransaction(int $transactionId): void;

    /** Мягкое удаление счёта (запрещено при наличии платежей). */
    public function delete(int $id): void;

    /** Восстановление мягко удалённого счёта. */
    public function restore(int $id): void;

    /** @param list<int> $ids
     *  @return array{applied:int,skipped:int,errors:list<array{id:int,message:string}>} */
    public function bulkStatus(array $ids, string $targetStatus): array;

    /** @param list<int> $ids
     *  @return array{deleted:int,skipped:int,errors:list<array{id:int,message:string}>} */
    public function bulkDelete(array $ids): array;
}