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

namespace App\Module\PaymentExecution\Domain\ValueObject;

use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Канал-независимое платёжное поручение (этап P3).
 *
 * Собирается `PaymentOrderBuilder` из согласованной заявки на оплату
 * (плательщик — юрлицо, получатель — контрагент), а дальше прокидывается в
 * выбранный канал (`PaymentChannelInterface::submit`), который мапит её в
 * свой DTO (OneC/`OneCPaymentOrder` для файла и Модульбанка, или
 * `BankPaymentOrder` для банковского API).
 *
 * Валюта — код ISO 4217; сумма — копейки (целые).
 */
final readonly class PaymentOrder
{
    public function __construct(
        public string $number,
        public DateTimeImmutable $date,
        public int $amountKopecks,
        public string $currency,
        public string $payerAccount,
        public string $payerName,
        public string $payerInn,
        public string $payerKpp,
        public string $payerBankName,
        public string $payerBik,
        public string $payerCorrAccount,
        public string $recipientAccount,
        public string $recipientName,
        public string $recipientInn,
        public string $recipientKpp,
        public string $recipientBankName,
        public string $recipientBik,
        public string $recipientCorrAccount,
        public string $purpose,
        public string $priority = '5',
        public ?int $vatRate = null,
        public ?int $bankConnectionId = null,
    ) {
        if (trim($number) === '') {
            throw new InvalidArgumentException('Payment order number must not be empty.');
        }
        if ($amountKopecks <= 0) {
            throw new InvalidArgumentException('Payment order amount must be positive.');
        }
        if (trim($payerAccount) === '' || trim($recipientAccount) === '') {
            throw new InvalidArgumentException('Payment order accounts must not be empty.');
        }
        if (strlen($currency) !== 3) {
            throw new InvalidArgumentException('Payment order currency must be a 3-letter code.');
        }
        if ($vatRate !== null && ($vatRate < 0 || $vatRate > 100)) {
            throw new InvalidArgumentException('Payment order VAT rate must be between 0 and 100.');
        }
    }
}
