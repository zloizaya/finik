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

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface PayrollPaymentRepositoryInterface
{
    public function findById(int $id): ?PayrollPayment;

    /**
     * Тот же `findById`, но с блокировкой строки `SELECT ... FOR UPDATE`:
     * вызывать внутри DB-транзакции перед выплатой, чтобы два параллельных
     * запроса не прошли проверку `isPaid()` на одной и той же строке.
     */
    public function findByIdForUpdate(int $id): ?PayrollPayment;

    /**
     * @return list<PayrollPayment>
     */
    public function findAll(
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array;

    /**
     * @return PaginatedResult<PayrollPayment>
     */
    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?string $sort = null,
        string $order = 'asc',
    ): PaginatedResult;

    /**
     * Начисления, период которых пересекается с [from, to] — для отчёта ФОТ.
     *
     * @return list<PayrollPayment>
     */
    public function findOverlapping(DateTimeImmutable $from, DateTimeImmutable $to): array;

    public function existsForEmployeeAndPeriod(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): bool;

    /**
     * Все начисления сотрудника за календарный год period_end (для YTD
     * прогрессивного НДФЛ и предела базы взносов), сортировка period_end, id.
     *
     * @return list<PayrollPayment>
     */
    public function findYearForEmployee(int $employeeId, int $year, ?int $excludeId = null): array;

    public function hasPayments(int $employeeId): bool;

    public function save(PayrollPayment $payment): void;

    public function delete(PayrollPayment $payment): void;

    /** Жёсткое удаление всех начислений (техническая подчистка БД). */
    public function deleteAll(): void;

    /**
     * Агрегаты начислений, пересекающих период (по сотруднику/валюте/дате
     * окончания периода), без гидратации сущностей.
     *
     * @param list<int>|null $legalEntityFilter ограничение по юрлицам сотрудников
     * @return list<\App\Module\Payroll\Domain\ValueObject\PayrollPeriodAggregate>
     */
    public function aggregateOverlapping(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Невыплаченное (status=calculated) нетто начислений, пересекающих период,
     * свёрнутое по валюте — резерв «к выплате сотрудникам» дашборда
     * собственника. Отменённые начисления не попадают.
     *
     * @param list<int>|null $legalEntityFilter ограничение по юрлицам сотрудников
     *
     * @return list<array{currency: string, total: int}>
     */
    public function aggregateUnpaidNet(DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null): array;

    /** @return list<PayrollPayment> */
    public function findByEmployeeForUpdate(int $employeeId): array;
}
