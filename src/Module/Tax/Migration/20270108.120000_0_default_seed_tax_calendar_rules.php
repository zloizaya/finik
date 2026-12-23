<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Tax\Migration;

use App\Module\Tax\Domain\ValueObject\TaxCalendarRuleDefaults;
use Cycle\Migrations\Migration;

/**
 * Заполняет базовые правила налогового календаря.
 *
 * Правила нужны production-окружению без запуска dev/test-команды `db:seed`,
 * иначе генерация календаря возвращает 0 созданных обязательств. Повторный
 * запуск безопасен: существующие комбинации regime/kind/periodicity пропускаются.
 */
class OrmDefaultSeedTaxCalendarRules extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        foreach (TaxCalendarRuleDefaults::definitions() as $definition) {
            $this->database()->execute(
                <<<'SQL'
                    INSERT INTO public.tax_calendar_rules
                        (regime, kind, periodicity, due_month_offset, due_day, is_active, note)
                    SELECT
                        :regime, :kind, :periodicity, :dueMonthOffset, :dueDay, true, :note
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM public.tax_calendar_rules
                        WHERE regime = :existingRegime
                          AND kind = :existingKind
                          AND periodicity = :existingPeriodicity
                    )
                SQL,
                [
                    'regime' => $definition['regime']->value,
                    'kind' => $definition['kind']->value,
                    'periodicity' => $definition['periodicity']->value,
                    'dueMonthOffset' => $definition['dueMonthOffset'],
                    'dueDay' => $definition['dueDay'],
                    'note' => $definition['note'],
                    'existingRegime' => $definition['regime']->value,
                    'existingKind' => $definition['kind']->value,
                    'existingPeriodicity' => $definition['periodicity']->value,
                ],
            );
        }
    }

    public function down(): void
    {
        foreach (TaxCalendarRuleDefaults::definitions() as $definition) {
            $this->database()->execute(
                <<<'SQL'
                    DELETE FROM public.tax_calendar_rules
                    WHERE regime = :regime
                      AND kind = :kind
                      AND periodicity = :periodicity
                SQL,
                [
                    'regime' => $definition['regime']->value,
                    'kind' => $definition['kind']->value,
                    'periodicity' => $definition['periodicity']->value,
                ],
            );
        }
    }
}
