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

use App\Module\Invoice\Domain\Entity\InvoicePayment;

interface InvoicePaymentRepositoryInterface
{
    /**
     * Платежи по счёту.
     *
     * @return list<InvoicePayment>
     */
    public function findByInvoice(int $invoiceId): array;

    /**
     * Платежи по набору счетов (для ленты сделки).
     *
     * @param list<int> $invoiceIds
     * @return list<InvoicePayment>
     */
    public function findByInvoiceIds(array $invoiceIds): array;

    /**
     * Платежи, созданные операцией (нужно при удалении операции).
     *
     * @return list<InvoicePayment>
     */
    public function findByTransaction(int $transactionId): array;

    /**
     * @return list<int>
     */
    public function findTransactionIdsByInvoice(int $invoiceId): array;

    public function save(InvoicePayment $payment): void;

    public function delete(InvoicePayment $payment): void;
}