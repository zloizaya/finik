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

namespace App\Module\Vat\Domain\Repository;

use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface VatInvoiceRepositoryInterface
{
    public function findById(int $id): ?VatInvoice;

    public function findWithDeleted(int $id): ?VatInvoice;

    /**
     * Постраничный срез реестра счетов-фактур в стабильном порядке.
     *
     * @return PaginatedResult<VatInvoice>
     */
    public function findPage(
        PaginationParams $params,
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
    ): PaginatedResult;

    /**
     * Счета-фактуры за период выдачи (issued_at в [from..to]), без удалённых.
     *
     * @return list<VatInvoice>
     */
    public function findByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $kind = null,
    ): array;

    /**
     * @return list<VatInvoice>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * Проверка уникальности номера (глобально, включая мягко удалённые —
     * иначе повторное использование номера упёрлось бы в уникальный индекс).
     */
    public function existsNumber(string $number, ?int $exceptId = null): bool;

    public function save(VatInvoice $invoice): void;

    /** Мягкое удаление счёта-фактуры. */
    public function delete(VatInvoice $invoice): void;

    /** Восстановление мягко удалённого счёта-фактуры. */
    public function restore(VatInvoice $invoice): void;

    /**
     * Итоги проводимых счетов-фактур по ставке/контрагенту за период.
     *
     * @return list<\App\Module\Vat\Domain\ValueObject\VatBookAggregateRow>
     */
    public function aggregateBookTotals(DateTimeImmutable $from, DateTimeImmutable $to, string $kind): array;
}
