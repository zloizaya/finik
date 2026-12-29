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

use function max;

/**
 * Кандидат на автоматическую оплату счёта банковской операцией.
 *
 * Не зависит от сущности Invoice: позволяет проверять правила матчинга
 * чистыми функциями без БД.
 */
final readonly class BankInvoiceCandidate
{
    public function __construct(
        private int $invoiceId,
        private string $number,
        private string $status,
        private string $kind,
        private string $currency,
        private ?int $counterpartyId,
        private ?string $counterpartyInn,
        private int $amount,
        private int $paidAmount,
    ) {
    }

    public function getInvoiceId(): int
    {
        return $this->invoiceId;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getCounterpartyInn(): ?string
    {
        return $this->counterpartyInn;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getPaidAmount(): int
    {
        return $this->paidAmount;
    }

    public function getOutstanding(): int
    {
        return max(0, $this->amount - $this->paidAmount);
    }
}
