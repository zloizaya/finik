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

namespace App\Module\PaymentSchedule\Domain\Service;

use App\Module\PaymentSchedule\Domain\Entity\ScheduledPayment;
use App\Module\PaymentSchedule\Domain\ValueObject\CashFlowForecastDay;
use DateTimeImmutable;

interface ScheduledPaymentServiceInterface
{
    /**
     * @return list<ScheduledPayment>
     */
    /**
     * @param list<int>|null $allowedProjectIds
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

    public function findById(int $id): ?ScheduledPayment;

    public function create(
        DateTimeImmutable $dueDate,
        int $amount,
        string $direction,
        string $currency = 'RUB',
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?int $invoiceId = null,
        ?int $walletId = null,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $projectId = null,
            ?int $departmentId = null,
): ScheduledPayment;

    /**
     * Обновление полей планового платежа. Ключи $fields (проверяются array_key_exists):
     * dueDate, amount, direction, currency, counterpartyId, contractId, invoiceId,
     * walletId, categoryId, description (пустая строка/явный null очищают поле),
     * cancel (bool) — отмена платежа.
     */
    public function update(int $id, array $fields): ScheduledPayment;

    /**
     * Регистрирует оплату существующей транзакцией по плановому платежу.
     */
    public function markPaid(int $scheduledId, int $transactionId, int $amount): ScheduledPayment;

    public function delete(int $id): void;

    /**
     * Прогноз остатков по дням на периоде [from; to].
     *
     * @return list<CashFlowForecastDay>
     */
    public function getForecast(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?string $baseCurrency = null,
    ): array;

    /**
     * @return array{
     *     rows: list<CashFlowForecastDay>,
     *     meta: array{
     *         openingBalanceDate: string,
     *         actualBalance: int,
     *         actualBalanceDate: string,
     *         baseCurrency: string,
     *         wallets: list<array{id: int, name: string, currency: string, balance: int, balanceBase: int, isActive: bool}>,
     *         warnings: list<string>
     *     }
     * }
     */
    public function getPaymentCalendar(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?string $baseCurrency = null,
    ): array;

    /**
     * Пометка просроченных платежей (status planned/partially_paid с dueDate < asOf).
     */
    public function overdueDetection(DateTimeImmutable $asOf): int;
}