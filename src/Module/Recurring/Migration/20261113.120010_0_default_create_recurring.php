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

namespace App\Module\Recurring\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Recurring: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateRecurring extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.recurring_rules (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    frequency character varying(16) NOT NULL,
                    "interval" integer DEFAULT 1 NOT NULL,
                    day_of_week integer,
                    day_of_month integer,
                    start_date date NOT NULL,
                    end_date date,
                    next_run_at date NOT NULL,
                    template text NOT NULL,
                    auto_create boolean DEFAULT false NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.recurring_rules_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.recurring_rules_id_seq OWNED BY public.recurring_rules.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.recurring_rules ALTER COLUMN id SET DEFAULT nextval('public.recurring_rules_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.recurring_rules
                    ADD CONSTRAINT recurring_rules_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE INDEX recurring_rules_index_frequency ON public.recurring_rules USING btree (frequency)
            SQL,
            <<<'SQL'
                CREATE INDEX recurring_rules_index_next_run_at_is_active ON public.recurring_rules USING btree (next_run_at, is_active)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.recurring_rules CASCADE;
            SQL);
    }

}
