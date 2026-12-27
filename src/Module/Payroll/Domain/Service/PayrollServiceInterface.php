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

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\ValueObject\PayrollRunResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface PayrollServiceInterface
{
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
     * @return list<PayrollPayment>
     */
    public function findAll(
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array;

    public function findById(int $id): ?PayrollPayment;

    /**
     * Рассчитать и сохранить начисление одному сотруднику за период.
     */
    public function create(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        bool $considerAbsences = true,
    ): PayrollPayment;

    /**
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): PayrollPayment;

    /**
     * Массовый расчёт начислений за период всем сотрудникам, работавшим в нём.
     * Повторный запуск пропускает сотрудников, у которых начисление уже есть.
     */
    public function calculatePeriod(
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        bool $considerAbsences = true,
    ): PayrollRunResult;

    /**
     * Пересчитать существующее calculated-начисление по текущим правилам.
     */
    public function recalculate(int $id, ?bool $considerAbsences = null): PayrollPayment;

    /**
     * Выплатить начисление: создаёт расходную операцию и связывает её с начислением.
     */
    public function pay(
        int $paymentId,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $amount = null,

    ): PayrollPayment;

    public function cancel(int $id): PayrollPayment;

    public function delete(int $id): void;
}
