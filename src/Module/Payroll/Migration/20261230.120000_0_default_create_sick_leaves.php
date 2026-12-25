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
 * Больничные листы (этап 7): ручные/эффективные данные для расчёта пособия,
 * снимок расчёта, доли работодателя и СФР, НДФЛ и взносы. Уникальность
 * номера больничного в рамках сотрудника действует для неотменённых записей.
 */
class OrmDefaultCreateSickLeaves extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.sick_leaves (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    certificate_number character varying(64) NOT NULL,
                    issue_date date NOT NULL,
                    start_date date NOT NULL,
                    end_date date NOT NULL,
                    cause character varying(32) NOT NULL,
                    status character varying(16) DEFAULT 'draft' NOT NULL,
                    manual_earnings_year1_kopecks bigint,
                    manual_earnings_year2_kopecks bigint,
                    insurance_experience_months_override integer,
                    policy_id integer,
                    breakdown jsonb,
                    employer_amount bigint DEFAULT 0 NOT NULL,
                    sfr_amount bigint DEFAULT 0 NOT NULL,
                    ndfl bigint DEFAULT 0 NOT NULL,
                    ndfl_employer bigint DEFAULT 0 NOT NULL,
                    ndfl_sfr bigint DEFAULT 0 NOT NULL,
                    contributions bigint DEFAULT 0 NOT NULL,
                    net_amount bigint DEFAULT 0 NOT NULL,
                    net_sfr_amount bigint DEFAULT 0 NOT NULL,
                    created_by_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT sick_leaves_cause_check CHECK (cause IN ('general_illness', 'work_injury', 'childcare', 'other')),
                    CONSTRAINT sick_leaves_status_check CHECK (status IN ('draft', 'approved', 'cancelled')),
                    CONSTRAINT sick_leaves_dates_check CHECK (start_date <= end_date),
                    CONSTRAINT sick_leaves_manual_earnings_year1_check CHECK (manual_earnings_year1_kopecks IS NULL OR manual_earnings_year1_kopecks >= 0),
                    CONSTRAINT sick_leaves_manual_earnings_year2_check CHECK (manual_earnings_year2_kopecks IS NULL OR manual_earnings_year2_kopecks >= 0),
                    CONSTRAINT sick_leaves_experience_override_check CHECK (insurance_experience_months_override IS NULL OR insurance_experience_months_override >= 0),
                    CONSTRAINT sick_leaves_employer_amount_check CHECK (employer_amount >= 0),
                    CONSTRAINT sick_leaves_sfr_amount_check CHECK (sfr_amount >= 0),
                    CONSTRAINT sick_leaves_ndfl_check CHECK (ndfl >= 0),
                    CONSTRAINT sick_leaves_ndfl_employer_check CHECK (ndfl_employer >= 0),
                    CONSTRAINT sick_leaves_ndfl_sfr_check CHECK (ndfl_sfr >= 0),
                    CONSTRAINT sick_leaves_contributions_check CHECK (contributions >= 0),
                    CONSTRAINT sick_leaves_net_amount_check CHECK (net_amount >= 0),
                    CONSTRAINT sick_leaves_net_sfr_amount_check CHECK (net_sfr_amount >= 0)
                )
            SQL,
            "CREATE SEQUENCE public.sick_leaves_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.sick_leaves_id_seq OWNED BY public.sick_leaves.id",
            "ALTER TABLE ONLY public.sick_leaves ALTER COLUMN id SET DEFAULT nextval('public.sick_leaves_id_seq'::regclass)",
            "ALTER TABLE ONLY public.sick_leaves ADD CONSTRAINT sick_leaves_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.sick_leaves ADD CONSTRAINT sick_leaves_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.sick_leaves ADD CONSTRAINT sick_leaves_fk_policy FOREIGN KEY (policy_id) REFERENCES public.payroll_policies(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.sick_leaves ADD CONSTRAINT sick_leaves_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX sick_leaves_index_employee_dates ON public.sick_leaves USING btree (employee_id, start_date, end_date)",
            "CREATE INDEX sick_leaves_index_employee_status ON public.sick_leaves USING btree (employee_id, status)",
            "CREATE INDEX sick_leaves_index_policy_id ON public.sick_leaves USING btree (policy_id)",
            "CREATE UNIQUE INDEX sick_leaves_unique_employee_certificate ON public.sick_leaves USING btree (employee_id, certificate_number) WHERE status <> 'cancelled'",
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.sick_leaves CASCADE',
            'DROP SEQUENCE IF EXISTS public.sick_leaves_id_seq',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
