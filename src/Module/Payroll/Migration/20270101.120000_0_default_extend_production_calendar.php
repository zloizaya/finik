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

use function date;
use function sprintf;

/**
 * Расширение производственного календаря: тип дня (working/weekend/holiday/
 * shortened), часы и эталонная база для сброса. Существующие дни получают
 * рабочий/выходной тип и 8/0 часов, is_working остаётся синхронизирован.
 * Эталонная база заполняется из уже настроенных лет и досоздаётся для
 * текущего и следующего года.
 */
class OrmDefaultExtendProductionCalendar extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            "ALTER TABLE public.production_calendar_days ADD COLUMN day_type character varying(16) DEFAULT 'working' NOT NULL",
            "ALTER TABLE public.production_calendar_days ADD COLUMN hours numeric(5,2) DEFAULT 8 NOT NULL",
            "ALTER TABLE ONLY public.production_calendar_days ADD CONSTRAINT production_calendar_days_day_type_check CHECK (day_type IN ('working', 'weekend', 'holiday', 'shortened'))",
            "ALTER TABLE ONLY public.production_calendar_days ADD CONSTRAINT production_calendar_days_hours_check CHECK (hours >= 0 AND hours <= 24)",
            <<<'SQL'
                UPDATE public.production_calendar_days
                SET day_type = CASE WHEN is_working THEN 'working' ELSE 'weekend' END,
                    hours = CASE WHEN is_working THEN 8 ELSE 0 END
            SQL,
            "ALTER TABLE ONLY public.production_calendar_days ADD CONSTRAINT production_calendar_days_working_sync_check CHECK (is_working = (day_type IN ('working', 'shortened')))",

            <<<'SQL'
                CREATE TABLE public.production_calendar_base_days (
                    id integer NOT NULL,
                    date date NOT NULL,
                    is_working boolean DEFAULT true NOT NULL,
                    day_type character varying(16) DEFAULT 'working' NOT NULL,
                    hours numeric(5,2) DEFAULT 8 NOT NULL,
                    note character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT production_calendar_base_days_day_type_check CHECK (day_type IN ('working', 'weekend', 'holiday', 'shortened')),
                    CONSTRAINT production_calendar_base_days_hours_check CHECK (hours >= 0 AND hours <= 24),
                    CONSTRAINT production_calendar_base_days_working_sync_check CHECK (is_working = (day_type IN ('working', 'shortened')))
                )
            SQL,
            "CREATE SEQUENCE public.production_calendar_base_days_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.production_calendar_base_days_id_seq OWNED BY public.production_calendar_base_days.id",
            "ALTER TABLE ONLY public.production_calendar_base_days ALTER COLUMN id SET DEFAULT nextval('public.production_calendar_base_days_id_seq'::regclass)",
            "ALTER TABLE ONLY public.production_calendar_base_days ADD CONSTRAINT production_calendar_base_days_pkey PRIMARY KEY (id)",
            "CREATE UNIQUE INDEX production_calendar_base_days_date_unique ON public.production_calendar_base_days USING btree (date)",

            <<<'SQL'
                INSERT INTO public.production_calendar_base_days
                    (date, is_working, day_type, hours, note, created_at, updated_at)
                SELECT date, is_working, day_type, hours, note, created_at, updated_at
                FROM public.production_calendar_days
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }

        $currentYear = (int) date('Y');
        foreach ([$currentYear, $currentYear + 1] as $year) {
            $from = sprintf('%04d-01-01', $year);
            $to = sprintf('%04d-12-31', $year);
            $this->database()->execute(<<<SQL
                INSERT INTO public.production_calendar_base_days
                    (date, is_working, day_type, hours, note, created_at)
                SELECT
                    day::date,
                    EXTRACT(ISODOW FROM day) < 6,
                    CASE WHEN EXTRACT(ISODOW FROM day) < 6 THEN 'working' ELSE 'weekend' END,
                    CASE WHEN EXTRACT(ISODOW FROM day) < 6 THEN 8 ELSE 0 END,
                    NULL,
                    CURRENT_TIMESTAMP
                FROM generate_series('{$from}'::date, '{$to}'::date, interval '1 day') AS day
                ON CONFLICT (date) DO NOTHING
            SQL);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.production_calendar_base_days CASCADE',
            'DROP SEQUENCE IF EXISTS public.production_calendar_base_days_id_seq',
            'ALTER TABLE public.production_calendar_days DROP CONSTRAINT IF EXISTS production_calendar_days_working_sync_check',
            'ALTER TABLE public.production_calendar_days DROP CONSTRAINT IF EXISTS production_calendar_days_hours_check',
            'ALTER TABLE public.production_calendar_days DROP CONSTRAINT IF EXISTS production_calendar_days_day_type_check',
            'ALTER TABLE public.production_calendar_days DROP COLUMN IF EXISTS hours',
            'ALTER TABLE public.production_calendar_days DROP COLUMN IF EXISTS day_type',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
