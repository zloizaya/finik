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

namespace App\Module\Payroll\Domain\Enum;

enum BenefitMode: string
{
    case INFORMATIONAL = 'informational';
    case EMPLOYER_PAID = 'employer_paid';

    public function label(): string
    {
        return match ($this) {
            self::INFORMATIONAL => 'Информационно (за счёт СФР)',
            self::EMPLOYER_PAID => 'Выплата работодателем',
        };
    }

    public function isInformational(): bool
    {
        return $this === self::INFORMATIONAL;
    }

    public function affectsPayroll(): bool
    {
        return $this === self::EMPLOYER_PAID;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
