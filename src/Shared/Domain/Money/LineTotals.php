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

namespace App\Shared\Domain\Money;

use App\Shared\Domain\Quantity\Quantity;
use InvalidArgumentException;

/**
 * Единый расчёт строки документа (сделки, счёта) со скидкой строки.
 *
 * Суммы — целые копейки, без float:
 * base = quantity × price;
 * lineDiscount = Rounding::percentOf(base, discountPercent);
 * amount = base − lineDiscount (итог строки после скидки строки);
 * vatAmount = Vat::included(amount, vatRate) — НДС включён в amount.
 */
final readonly class LineTotals
{
    public function __construct(
        public int $subtotal,
        public int $discountAmount,
        public int $amount,
        public int $vatAmount,
    ) {
    }

    public static function calculate(
        string $quantity,
        int $price,
        ?int $vatRate,
        int $discountPercent,
    ): self {
        if ($discountPercent < 0 || $discountPercent > 100) {
            throw new InvalidArgumentException('Скидка должна быть от 0 до 100%.');
        }

        $subtotal = Quantity::fromString($quantity)->multiplyKopecks($price);
        $discountAmount = Rounding::percentOf($subtotal, $discountPercent);
        $amount = $subtotal - $discountAmount;

        return new self(
            subtotal: $subtotal,
            discountAmount: $discountAmount,
            amount: $amount,
            vatAmount: Vat::included($amount, $vatRate),
        );
    }
}
