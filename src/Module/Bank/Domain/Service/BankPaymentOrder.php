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

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Платёжное поручение в форме, которую принимают банковские API загрузки
 * (Модульбанк — `operation-upload/1c` в формате «Клиент-Банк»).
 *
 * Собственная DTO банковского модуля: контракт провайдера не ссылается на
 * типы других модулей (PaymentExecution/OneC), мост — маппинг в
 * `App\Module\Bank\Infrastructure\Provider\Modulbank`.
 */
final readonly class BankPaymentOrder
{
    public function __construct(
        public string $number,
        public DateTimeImmutable $date,
        public int $amountKopecks,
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
    }
}
