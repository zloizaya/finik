<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Tax\Domain\ValueObject;

use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxPeriodicity;
use App\Shared\Domain\Tax\TaxRegime;

/**
 * Базовый справочник правил налогового календаря.
 *
 * Значения используются миграцией (таблица `tax_calendar_rules` должна быть
 * заполнена и в production) и командой `db:seed`. Менять состав можно только
 * вместе с новой миграцией: уже применённая миграция должна оставаться
 * воспроизводимой.
 */
final class TaxCalendarRuleDefaults
{
    /**
     * @return list<array{
     *     regime: TaxRegime,
     *     kind: TaxObligationKind,
     *     periodicity: TaxPeriodicity,
     *     dueMonthOffset: int,
     *     dueDay: int,
     *     note: string
     * }>
     */
    public static function definitions(): array
    {
        $definitions = [];
        foreach (TaxRegime::cases() as $regime) {
            $definitions[] = [
                'regime' => $regime,
                'kind' => TaxObligationKind::UsnAdvance,
                'periodicity' => TaxPeriodicity::Quarterly,
                'dueMonthOffset' => 1,
                'dueDay' => 28,
                'note' => 'УСН: авансовые платежи (упрощённо)',
            ];
            $definitions[] = [
                'regime' => $regime,
                'kind' => TaxObligationKind::UsnYear,
                'periodicity' => TaxPeriodicity::Yearly,
                'dueMonthOffset' => 3,
                'dueDay' => 28,
                'note' => 'УСН: годовой налог (упрощённо)',
            ];
            $definitions[] = [
                'regime' => $regime,
                'kind' => TaxObligationKind::Ndfl,
                'periodicity' => TaxPeriodicity::Monthly,
                'dueMonthOffset' => 1,
                'dueDay' => 28,
                'note' => 'НДФЛ (упрощённо)',
            ];
            $definitions[] = [
                'regime' => $regime,
                'kind' => TaxObligationKind::Insurance,
                'periodicity' => TaxPeriodicity::Monthly,
                'dueMonthOffset' => 1,
                'dueDay' => 28,
                'note' => 'Страховые взносы (упрощённо)',
            ];
        }

        $definitions[] = [
            'regime' => TaxRegime::PATENT,
            'kind' => TaxObligationKind::Patent,
            'periodicity' => TaxPeriodicity::Quarterly,
            'dueMonthOffset' => 1,
            'dueDay' => 28,
            'note' => 'Патент (упрощённо)',
        ];
        $definitions[] = [
            'regime' => TaxRegime::OSNO,
            'kind' => TaxObligationKind::OsnoVat,
            'periodicity' => TaxPeriodicity::Quarterly,
            'dueMonthOffset' => 1,
            'dueDay' => 25,
            'note' => 'НДС (упрощённо)',
        ];
        $definitions[] = [
            'regime' => TaxRegime::OSNO,
            'kind' => TaxObligationKind::OsnoProfit,
            'periodicity' => TaxPeriodicity::Quarterly,
            'dueMonthOffset' => 1,
            'dueDay' => 28,
            'note' => 'Налог на прибыль (упрощённо)',
        ];

        return $definitions;
    }
}
