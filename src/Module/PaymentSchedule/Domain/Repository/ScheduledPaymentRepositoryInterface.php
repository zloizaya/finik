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

namespace App\Module\PaymentSchedule\Domain\Repository;

use App\Module\PaymentSchedule\Domain\Entity\ScheduledPayment;
use DateTimeImmutable;

interface ScheduledPaymentRepositoryInterface
{
    public function findById(int $id): ?ScheduledPayment;

    /**
     * Тот же `findById`, но с блокировкой строки `SELECT ... FOR UPDATE`:
     * вызывать внутри DB-транзакции перед оплатой, чтобы два параллельных
     * запроса не прошли проверку `outstanding` на одной и той же строке.
     */
    public function findByIdForUpdate(int $id): ?ScheduledPayment;

    /**
     * Список плановых платежей с фильтрами (все опциональны), стабильный порядок.
     *
     * @return list<ScheduledPayment>
     */
    /**
     * @param list<int>|null $allowedProjectIds null = без ограничения
     * @return list<ScheduledPayment>
     */
    public function findAll(
        ?int $walletId = null,
        ?string $direction = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Платежи со сроком в диапазоне [from; to] (опционально по кошельку). Для прогноза.
     *
     * @return list<ScheduledPayment>
     */
    public function findForForecast(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?int $projectId = null,
    ): array;

    /**
     * Открытые (не оплаченные и не отменённые) платежи со сроком <= to:
     * planned, partially_paid, overdue. Просроченные включаются — для
     * прогноза они так или иначе лягут на первые дни окна.
     *
     * @return list<ScheduledPayment>
     */
    public function findOpenUpTo(DateTimeImmutable $to, ?int $walletId = null): array;

    public function save(ScheduledPayment $payment): void;

    public function delete(ScheduledPayment $payment): void;
}