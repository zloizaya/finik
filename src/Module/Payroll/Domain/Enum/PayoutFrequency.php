<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Payroll\Domain\Enum;

enum PayoutFrequency: string
{
    case MONTHLY = 'monthly';
    case TWICE_MONTHLY = 'twice_monthly';
    case WEEKLY = 'weekly';

    public function label(): string
    {
        return match ($this) {
            self::MONTHLY => 'Раз в месяц',
            self::TWICE_MONTHLY => 'Два раза в месяц',
            self::WEEKLY => 'Раз в неделю',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
