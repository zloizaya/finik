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

namespace App\Module\Payroll\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Результат расчёта начисления за период. Все суммы — в копейках.
 *
 * @psalm-immutable
 */
final readonly class PayrollAmount
{
    public function __construct(
        public int $gross,
        public int $ndfl,
        public int $contributions,
        public int $net,
        public string $currency,
        public int $months,
    ) {
        if ($gross < 0 || $ndfl < 0 || $contributions < 0 || $net < 0) {
            throw new InvalidArgumentException('Payroll amounts must not be negative.');
        }

        if ($net !== $gross - $ndfl) {
            throw new InvalidArgumentException('Net amount must equal gross minus NDFL.');
        }
    }
}
