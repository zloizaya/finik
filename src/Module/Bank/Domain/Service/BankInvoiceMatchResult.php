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

namespace App\Module\Bank\Domain\Service;

/**
 * Результат автоматической привязки банковской операции к счёту.
 */
final readonly class BankInvoiceMatchResult
{
    public function __construct(
        private int $invoiceId,
        private int $paymentId,
        private string $invoiceNumber,
        private int $amount,
    ) {
    }

    public function getInvoiceId(): int
    {
        return $this->invoiceId;
    }

    public function getPaymentId(): int
    {
        return $this->paymentId;
    }

    public function getInvoiceNumber(): string
    {
        return $this->invoiceNumber;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }
}
