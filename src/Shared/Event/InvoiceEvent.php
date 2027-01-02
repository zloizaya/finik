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

namespace App\Shared\Event;

/**
 * Имена бизнес-событий модуля Invoice.
 *
 * Как и `TransactionEvent`, события публикуются модулем-эмиттером, а на них
 * подписываются другие модули (см. `config/common/events/`). Invoice создаёт
 * операции оплаты через контракт Transaction, поэтому прямая зависимость
 * Invoice → Approval дала бы цикл сервисов — отсюда событие.
 */
final class InvoiceEvent
{
    /**
     * Счёт создан. Контекст: `invoiceId` (int), `kind` (receivable|payable),
     * `amount` (int, копейки).
     */
    public const CREATED = 'invoice.created';

    /**
     * Счёт удалён. Контекст: `invoiceId` (int).
     */
    public const DELETED = 'invoice.deleted';

    /**
     * Счёт обновлён, дата счёта изменилась.
     *
     * Контекст: `invoiceId` (int), `issuedAt` (Y-m-d — новая дата),
     * `previousIssuedAt` (Y-m-d — прежняя дата). Слушатель DocumentFlow
     * синхронизирует дату связанных сформированных документов.
     */
    public const UPDATED = 'invoice.updated';

    /**
     * Зарегистрирован платёж по счёту (после commit транзакции).
     *
     * Контекст: `invoiceId` (int), `dealId` (int|null), `paymentId` (int),
     * `amount` (int, копейки — сумма этого платежа), `paidAmount` (int),
     * `outstanding` (int), `fullyPaid` (bool), `paidAt` (Y-m-d).
     */
    public const PAYMENT_REGISTERED = 'invoice.payment_registered';
}
