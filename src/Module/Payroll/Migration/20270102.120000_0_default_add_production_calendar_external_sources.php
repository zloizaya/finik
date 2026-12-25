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

namespace App\Module\Payroll\Migration;

use Cycle\Migrations\Migration;

/**
 * Источник дня и признак ручной правки в производственном календаре,
 * а также кеш ответов внешних источников.
 *
 * Существующие дни сравниваются с эталонной базой: совпадающие получают
 * `source = base`, отличающиеся — `source = manual`, `is_override = true`.
 */
class OrmDefaultAddProductionCalendarExternalSources extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            "ALTER TABLE public.production_calendar_days ADD COLUMN source character varying(16) DEFAULT 'base' NOT NULL",
            "ALTER TABLE public.production_calendar_days ADD COLUMN is_override boolean DEFAULT false NOT NULL",
            "ALTER TABLE ONLY public.production_calendar_days ADD CONSTRAINT production_calendar_days_source_check CHECK (source IN ('base', 'manual', 'external', 'forecast'))",
            <<<'SQL'
                UPDATE public.production_calendar_days d
                SET source = CASE WHEN EXISTS (
                        SELECT 1
                        FROM public.production_calendar_base_days b
                        WHERE b.date = d.date
                          AND b.day_type = d.day_type
                          AND b.hours = d.hours
                          AND b.is_working = d.is_working
                          AND b.note IS NOT DISTINCT FROM d.note
                    ) THEN 'base' ELSE 'manual' END,
                    is_override = CASE WHEN EXISTS (
                        SELECT 1
                        FROM public.production_calendar_base_days b
                        WHERE b.date = d.date
                          AND b.day_type = d.day_type
                          AND b.hours = d.hours
                          AND b.is_working = d.is_working
                          AND b.note IS NOT DISTINCT FROM d.note
                    ) THEN false ELSE true END
            SQL,
            <<<'SQL'
                CREATE TABLE public.payroll_calendar_external_cache (
                    year integer NOT NULL,
                    source character varying(64) NOT NULL,
                    days jsonb NOT NULL,
                    fetched_at timestamp(0) without time zone NOT NULL,
                    expires_at timestamp(0) without time zone,
                    forecast boolean DEFAULT false NOT NULL,
                    fetched_by character varying(64),
                    CONSTRAINT payroll_calendar_external_cache_pkey PRIMARY KEY (year)
                )
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.payroll_calendar_external_cache CASCADE',
            'ALTER TABLE public.production_calendar_days DROP CONSTRAINT IF EXISTS production_calendar_days_source_check',
            'ALTER TABLE public.production_calendar_days DROP COLUMN IF EXISTS is_override',
            'ALTER TABLE public.production_calendar_days DROP COLUMN IF EXISTS source',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
