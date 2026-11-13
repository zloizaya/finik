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

namespace App\Module\Budget\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Budget: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateBudget extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.budget (
                    created_at timestamp(0) without time zone DEFAULT now() NOT NULL,
                    updated_at timestamp(0) without time zone,
                    id integer NOT NULL,
                    "limit" bigint NOT NULL,
                    period_start timestamp(0) without time zone NOT NULL,
                    period_end timestamp(0) without time zone NOT NULL,
                    threshold_percent integer NOT NULL,
                    category_id integer,
                    plan_amount bigint,
                    deleted_at timestamp(0) without time zone,
                    project_id bigint,
                    department_id bigint,
                    CONSTRAINT budget_threshold_percent_range_check CHECK (((threshold_percent >= 0) AND (threshold_percent <= 100)))
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.budget_plans (
                    id integer NOT NULL,
                    budget_id bigint NOT NULL,
                    period_start date NOT NULL,
                    period_end date NOT NULL,
                    amount bigint NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT budget_plans_amount_nonnegative_check CHECK ((amount >= 0))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.budget_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.budget_plans_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.budget_id_seq OWNED BY public.budget.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.budget_plans_id_seq OWNED BY public.budget_plans.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.budget ALTER COLUMN id SET DEFAULT nextval('public.budget_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.budget_plans ALTER COLUMN id SET DEFAULT nextval('public.budget_plans_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.budget
                    ADD CONSTRAINT budget_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.budget_plans
                    ADD CONSTRAINT budget_plans_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.budget
                    ADD CONSTRAINT budget_fk_department FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.budget
                    ADD CONSTRAINT budget_foreign_category_id_6ab1338c7627b FOREIGN KEY (category_id) REFERENCES public.category(id) ON UPDATE SET NULL ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.budget
                    ADD CONSTRAINT budget_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.budget_plans
                    ADD CONSTRAINT budget_plans_foreign_budget_id FOREIGN KEY (budget_id) REFERENCES public.budget(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX budget_index_category_id_6ab1338c761b7 ON public.budget USING btree (category_id)
            SQL,
            <<<'SQL'
                CREATE INDEX budget_index_department_id ON public.budget USING btree (department_id)
            SQL,
            <<<'SQL'
                CREATE INDEX budget_index_project_id ON public.budget USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX budget_plans_index_budget_id_6aca62e18ea34 ON public.budget_plans USING btree (budget_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX budget_plans_index_budget_id_period_start ON public.budget_plans USING btree (budget_id, period_start)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.budget_plans, public.budget CASCADE;
            SQL);
    }

}
