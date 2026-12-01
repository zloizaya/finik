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

namespace App\Module\CrmAutomation\Migration;

use Cycle\Migrations\Migration;

/**
 * PR2: идемпотентность событий/ручных запусков и факты периодических
 * срабатываний `(ruleId, periodKey)`.
 */
class OrmDefaultCrmAutomationPr2 extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.crm_automation_idempotency (
                    idempotency_key character varying(255) NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_automation_schedule_run (
                    id integer NOT NULL,
                    rule_id integer NOT NULL,
                    period_key character varying(32) NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_automation_schedule_run_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_automation_schedule_run_id_seq OWNED BY public.crm_automation_schedule_run.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_schedule_run
                    ALTER COLUMN id SET DEFAULT nextval('public.crm_automation_schedule_run_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_idempotency
                    ADD CONSTRAINT crm_automation_idempotency_pkey PRIMARY KEY (idempotency_key)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_schedule_run
                    ADD CONSTRAINT crm_automation_schedule_run_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_schedule_run
                    ADD CONSTRAINT crm_automation_schedule_run_fk_rule FOREIGN KEY (rule_id) REFERENCES public.crm_automation_rule(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_automation_schedule_run_unique_rule_period ON public.crm_automation_schedule_run USING btree (rule_id, period_key)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_schedule_run_index_created ON public.crm_automation_schedule_run USING btree (created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_idempotency_index_created ON public.crm_automation_idempotency USING btree (created_at)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.crm_automation_schedule_run CASCADE;',
            'DROP SEQUENCE IF EXISTS public.crm_automation_schedule_run_id_seq;',
            'DROP TABLE IF EXISTS public.crm_automation_idempotency CASCADE;',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
