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

namespace App\Module\Vat\Domain\Service;

use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface VatInvoiceServiceInterface
{
    public function findById(int $id): ?VatInvoice;

    /**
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
     * @return list<VatInvoice>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * Создаёт счёт-фактуру в статусе draft. Сумма НДС и итог вычисляются
     * из $netAmount и $vatRate; переданные $givenVatAmount/$givenGrossAmount,
     * если заданы, должны совпадать с расчётными.
     */
    public function create(
        string $number,
        ?int $counterpartyId,
        string $kind,
        DateTimeImmutable $issuedAt,
        int $netAmount,
        int $vatRate,
        ?int $contractId = null,
        ?int $invoiceId = null,
        ?int $givenVatAmount = null,
        ?int $givenGrossAmount = null,
        ?int $contactId = null,
    ): VatInvoice;

    /**
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): VatInvoice;

    /** Выпуск счёта-фактуры: draft → issued. */
    public function issue(int $id): VatInvoice;

    /** Отмена счёта-фактуры: draft|issued → cancelled. */
    public function cancel(int $id): VatInvoice;

    /** Оплата счёта-фактуры: issued → paid. */
    public function pay(int $id): VatInvoice;

    /** Мягкое удаление (доступно из любого статуса, пишется в аудит). */
    public function delete(int $id): void;

    /** Восстановление мягко удалённого счёта-фактуры. */
    public function restore(int $id): void;
}
