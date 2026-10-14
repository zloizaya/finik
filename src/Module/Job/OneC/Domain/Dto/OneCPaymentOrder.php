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

namespace App\Module\Job\OneC\Domain\Dto;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Платёжное поручение для файла обмена «Клиент-Банк» (`1CClientBankExchange`).
 *
 * Формат описан в стандарте 1С (v8.1c.ru → «Стандарт обмена с системами
 * «Клиент банка»»); идентификаторы реквизитов — `ПлательщикСчет`,
 * `ПолучательБИК`, `НазначениеПлатежа` и т. д. Денежная сумма хранится в
 * копейках и в файл превращается целочисленно (`Rounding`/float запрещены).
 */
final readonly class OneCPaymentOrder
{
    public const DOC_TYPE = 'Платежное поручение';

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

    /**
     * Копейки → «1234.56» без float (деление целочисленно).
     */
    public function amount(): string
    {
        return sprintf('%d.%02d', intdiv($this->amountKopecks, 100), $this->amountKopecks % 100);
    }

    /**
     * Назначение платежа с приложенной ставкой НДС (по конвенции документа).
     */
    public function purposeWithVat(): string
    {
        $purpose = trim($this->purpose);

        if ($this->vatRate === null) {
            return $purpose;
        }

        $vat = sprintf('НДС %d%%', $this->vatRate);

        return $purpose === '' ? $vat : $purpose . '; ' . $vat;
    }
}
