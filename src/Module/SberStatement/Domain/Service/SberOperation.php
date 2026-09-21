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

namespace App\Module\SberStatement\Domain\Service;

use DateTimeImmutable;

/**
 * Операция из выписки SberAPI.
 *
 * Сумма передаётся в копейках (как и в Finik) со знаком направления:
 * отрицательная — расход (дебе), положительная — доход (кредит).
 */
final readonly class SberOperation
{
    public function __construct(
        private string $operationId,
        private DateTimeImmutable $date,
        private int $amount,
        private ?string $payerName = null,
        private ?string $recipientName = null,
        private ?string $paymentPurpose = null,
        private ?string $payerInn = null,
        private ?string $recipientInn = null,
    ) {
    }

    public function getOperationId(): string
    {
        return $this->operationId;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getPayerName(): ?string
    {
        return $this->payerName;
    }

    public function getRecipientName(): ?string
    {
        return $this->recipientName;
    }

    public function getPaymentPurpose(): ?string
    {
        return $this->paymentPurpose;
    }

    public function getPayerInn(): ?string
    {
        return $this->payerInn;
    }

    public function getRecipientInn(): ?string
    {
        return $this->recipientInn;
    }
}