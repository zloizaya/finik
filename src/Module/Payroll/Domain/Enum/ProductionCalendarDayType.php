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

enum ProductionCalendarDayType: string
{
    case WORKING = 'working';
    case WEEKEND = 'weekend';
    case HOLIDAY = 'holiday';
    case SHORTENED = 'shortened';

    public function label(): string
    {
        return match ($this) {
            self::WORKING => 'Рабочий',
            self::WEEKEND => 'Выходной',
            self::HOLIDAY => 'Праздничный',
            self::SHORTENED => 'Сокращённый',
        };
    }

    public function isWorking(): bool
    {
        return $this === self::WORKING || $this === self::SHORTENED;
    }

    /** Нормативная длительность дня в часах по умолчанию. */
    public function defaultHours(): float
    {
        return match ($this) {
            self::WORKING => 8.0,
            self::SHORTENED => 7.0,
            self::WEEKEND, self::HOLIDAY => 0.0,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
