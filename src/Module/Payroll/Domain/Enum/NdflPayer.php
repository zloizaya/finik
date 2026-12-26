<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Payroll\Domain\Enum;

enum NdflPayer: string
{
    case COMPANY = 'company';
    case EMPLOYEE = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::COMPANY => 'Компания (налоговый агент)',
            self::EMPLOYEE => 'Сотрудник самостоятельно',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
