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

namespace App\Module\Invoice\Domain\ValueObject;

use App\Shared\Domain\Money\Rounding;
use InvalidArgumentException;

/**
 * Итоги счёта после скидок. Все суммы — целые копейки.
 */
final readonly class InvoiceTotals
{
    /**
     * @param list<InvoiceLineTotals> $lines
     */
    public function __construct(
        /** Сумма до всех скидок: сумма баз строк либо ручная сумма до скидки. */
        public int $subtotal,
        /** Сумма скидок строк. */
        public int $lineDiscountAmount,
        /** Сумма скидки по счёту. */
        public int $invoiceDiscountAmount,
        /** Итоговая сумма к оплате (legacy-поле amount). */
        public int $amount,
        /** Сумма НДС по строкам (для ручного счёта — 0). */
        public int $vatAmount,
        public array $lines = [],
    ) {
    }

    public function getTotalAmount(): int
    {
        return $this->amount;
    }

    /**
     * Ручной счёт без позиций: сумма до скидки вводится вручную.
     */
    public static function manual(int $subtotal, int $discountPercent): self
    {
        if ($subtotal < 0) {
            throw new InvalidArgumentException('Сумма счёта не может быть отрицательной.');
        }
        if ($discountPercent < 0 || $discountPercent > 100) {
            throw new InvalidArgumentException('Скидка должна быть от 0 до 100%.');
        }

        $invoiceDiscount = Rounding::percentOf($subtotal, $discountPercent);

        return new self(
            subtotal: $subtotal,
            lineDiscountAmount: 0,
            invoiceDiscountAmount: $invoiceDiscount,
            amount: $subtotal - $invoiceDiscount,
            vatAmount: 0,
            lines: [],
        );
    }
}
