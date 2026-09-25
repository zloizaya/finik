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

use function number_format;

/**
 * Форматирование денежных сумм для документов (PDF): копейки → «12 345,67 ₽».
 * Разделитель разрядов — неразрывный пробел, десятичная запятая — по русской норме.
 */
final class MoneyFormatter
{
    private const MINOR_UNITS = 100;

    private const CURRENCY_SYMBOLS = [
        'RUB' => '₽',
        'USD' => '$',
        'EUR' => '€',
        'KZT' => '₸',
        'BYN' => 'Br',
    ];

    public static function format(int $minorUnits, string $currency = 'RUB', bool $withSymbol = true): string
    {
        $formatted = number_format($minorUnits / self::MINOR_UNITS, 2, ',', "\u{00A0}");
        $symbol = self::CURRENCY_SYMBOLS[$currency] ?? $currency;

        return $withSymbol ? $formatted . "\u{00A0}" . $symbol : $formatted;
    }

    public static function currencySymbol(string $currency): string
    {
        return self::CURRENCY_SYMBOLS[$currency] ?? $currency;
    }
}
