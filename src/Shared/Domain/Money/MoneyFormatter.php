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

use function max;
use function min;
use function number_format;

/**
 * Форматирование денежных сумм для документов (PDF): минорные единицы →
 * «12 345,67 ₽». Разделитель разрядов — неразрывный пробел, десятичная
 * запятая — по русской норме. Масштаб валюты задаётся явно (по умолчанию 2).
 */
final class MoneyFormatter
{
    private const CURRENCY_SYMBOLS = [
        'RUB' => '₽',
        'USD' => '$',
        'EUR' => '€',
        'KZT' => '₸',
        'BYN' => 'Br',
    ];

    /**
     * @param int $minorUnits масштаб валюты (2 — копейки, 0 — иены, 3 — динары)
     */
    public static function format(
        int $minorUnits,
        string $currency = 'RUB',
        bool $withSymbol = true,
        int $scale = 2,
    ): string {
        $scale = max(0, min(4, $scale));
        $divisor = 10 ** $scale;
        $formatted = number_format($minorUnits / $divisor, $scale, ',', "\u{00A0}");
        $symbol = self::CURRENCY_SYMBOLS[$currency] ?? $currency;

        return $withSymbol ? $formatted . "\u{00A0}" . $symbol : $formatted;
    }

    public static function currencySymbol(string $currency): string
    {
        return self::CURRENCY_SYMBOLS[$currency] ?? $currency;
    }
}
