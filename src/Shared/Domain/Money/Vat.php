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

use InvalidArgumentException;

use function sprintf;

/**
 * НДС, включённый в цену. Сумма строки уже содержит налог.
 */
final class Vat
{
    public static function included(int $grossKopecks, ?int $rate): int
    {
        if ($rate === null || $rate === 0) {
            return 0;
        }
        if ($rate < 0 || $rate > 100) {
            throw new InvalidArgumentException(sprintf('VAT rate must be between 0 and 100, %d given.', $rate));
        }

        return Rounding::halfUp($grossKopecks * $rate, 100 + $rate);
    }
}
