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

namespace App\Module\PaymentRequest\Domain\Repository;

use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface PaymentRequestRepositoryInterface
{
    public function findById(int $id): ?PaymentRequest;

    /**
     * @param list<int>|null $allowedIds ограничение по правам (проектам)
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $projectId = null,
        ?array $allowedIds = null,
    ): PaginatedResult;

    /**
     * @return list<PaymentRequest>
     */
    public function findByProject(int $projectId): array;

    /**
     * @return list<PaymentRequest>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * Количество существующих номеров с указанным префиксом (для генерации
     * номера PR-ГГГГММДД-NNN). Считаем по префиксу номера, а не по дате
     * создания: несколько заявок с одинаковой dueDate создаются в разные дни,
     * а номер должен оставаться уникальным.
     */
    public function countByNumberPrefix(string $prefix): int;

    /**
     * Сумма согласованных, но не оплаченных заявок (committed) в рамках бюджета.
     *
     * Учитываются заявки со статусом approved|pending (согласование начато),
     * с dueDate <= asOf, исключая саму заявку ($excludeId).
     * Если у бюджета задан projectId — учитываются и заявки с budgetId IS NULL,
     * привязанные к тому же проекту.
     */
    public function sumCommitted(int $budgetId, ?int $projectId, DateTimeImmutable $asOf, int $excludeId = 0): int;

    /**
     * Согласованные, но не оплаченные заявки со сроком <= to (прогноз
     * кассовых разрывов). Просроченные включаются — они лягут на первые дни
     * окна. Ограничение по кошельку опционально.
     *
     * @return list<PaymentRequest>
     */
    public function findApprovedUnpaidUpTo(DateTimeImmutable $to, ?int $walletId = null): array;

    public function save(PaymentRequest $paymentRequest): void;

    public function delete(PaymentRequest $paymentRequest): void;
}