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

namespace App\Module\Invoice\Domain\Repository;

use App\Module\Invoice\Domain\Entity\Invoice;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface InvoiceRepositoryInterface
{
    public function findById(int $id): ?Invoice;

    /**
     * Тот же `findById`, но с блокировкой строки `SELECT ... FOR UPDATE`:
     * вызывать внутри DB-транзакции перед регистрацией оплаты, чтобы два
     * параллельных платежа не прошли проверку `outstanding` на одной строке.
     */
    public function findByIdForUpdate(int $id): ?Invoice;

    public function findWithDeleted(int $id): ?Invoice;

    /**
     * @return list<Invoice>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * Просроченные счета на дату $asOf (dueAt < asOf, не paid/cancelled).
     *
     * @return list<Invoice>
     */
    public function findOverdue(DateTimeImmutable $asOf): array;

    /**
     * Неоплаченные счета (статус != paid/cancelled).
     *
     * @return list<Invoice>
     */
    public function findUnpaid(): array;

    /**
     * @return list<Invoice>
     */
    public function findByContract(int $contractId): array;

    /**
     * Счета сделки CRM в порядке `id ASC`.
     *
     * @return list<Invoice>
     */
    public function findByDealId(int $dealId): array;

    /**
     * Фильтрованный список в стабильном порядке.
     *
     * @return list<Invoice>
     */
    public function findAll(
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
        ?int $departmentId = null,
        ?int $dealId = null,
    ): array;

    /**
     * Постраничный срез списка счетов с теми же фильтрами, что и findAll().
     *
     * @param PaginationParams $params
     * @param list<int>|null $allowedProjectIds null = без ограничения, [] = ни одного
     * @return PaginatedResult<Invoice>
     */
    public function findPage(
        PaginationParams $params,
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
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
     * Проверка уникальности номера в рамках получателя (исключая $exceptId).
     * При наличии контрагента номер уникален в его рамках, иначе — в рамках контакта.
     */
    public function existsNumber(
        ?int $counterpartyId,
        string $number,
        ?int $exceptId = null,
        ?int $contactId = null,
    ): bool;

    public function save(Invoice $invoice): void;

    /** Мягкое удаление счёта. */
    public function delete(Invoice $invoice): void;

    /** Восстановление мягко удалённого счёта. */
    public function restore(Invoice $invoice): void;

    /**
     * Остаток к оплате по неоплаченным счетам kind на дату: сгруппировано по
     * (counterparty, валюте), с разбиением просрочки на бакеты.
     * Опциональный projectId ограничивает счета проектом.
     * Опциональный legalEntityFilter ограничивает счета юрлицами.
     *
     * @return list<\App\Module\Invoice\Domain\ValueObject\CounterpartyOutstandingAggregate>
     */
    public function aggregateOutstandingByCounterparty(
        DateTimeImmutable $asOf,
        string $kind,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Остаток к оплате по неоплаченным счетам kind со сроком оплаты не позже
     * `$dueUpTo`, свёрнутый по валюте (резерв кредиторки дашборда собственника).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<array{currency: string, total: int, count: int}>
     */
    public function aggregateOutstandingDueUpTo(
        DateTimeImmutable $dueUpTo,
        string $kind,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Агрегат выставленных счетов за период (метод начисления P&L):
     * счёт учитывается по дате выставления (issuedAt), если он не черновик и
     * не отменён. Сгруппировано по kind/валюте/дате, стабильный порядок.
     * Опциональный projectId ограничивает счета проектом.
     * Опциональный legalEntityFilter ограничивает счета юрлицами.
     *
     * @return list<\App\Module\Invoice\Domain\ValueObject\InvoicePeriodTotals>
     */
    public function aggregateIssuedByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;
}