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
 * Статутный расчёт ФОТ РФ: эффективные политики, производственный календарь,
 * профили сотрудников и корректировки. Начисления получают nullable-ссылки
 * на политику и снимок расчёта; старые строки остаются legacy без бэкфилла.
 */
class OrmDefaultCreatePayrollStatutory extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.payroll_policies (
                    id integer NOT NULL,
                    effective_from date NOT NULL,
                    name character varying(255) NOT NULL,
                    status character varying(16) DEFAULT 'active' NOT NULL,
                    config jsonb NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT payroll_policies_status_check CHECK (status IN ('active', 'archived'))
                )
            SQL,
            "CREATE SEQUENCE public.payroll_policies_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.payroll_policies_id_seq OWNED BY public.payroll_policies.id",
            "ALTER TABLE ONLY public.payroll_policies ALTER COLUMN id SET DEFAULT nextval('public.payroll_policies_id_seq'::regclass)",
            "ALTER TABLE ONLY public.payroll_policies ADD CONSTRAINT payroll_policies_pkey PRIMARY KEY (id)",
            "CREATE UNIQUE INDEX payroll_policies_effective_from_unique ON public.payroll_policies USING btree (effective_from)",

            <<<'SQL'
                CREATE TABLE public.production_calendar_days (
                    id integer NOT NULL,
                    date date NOT NULL,
                    is_working boolean DEFAULT true NOT NULL,
                    note character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            "CREATE SEQUENCE public.production_calendar_days_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.production_calendar_days_id_seq OWNED BY public.production_calendar_days.id",
            "ALTER TABLE ONLY public.production_calendar_days ALTER COLUMN id SET DEFAULT nextval('public.production_calendar_days_id_seq'::regclass)",
            "ALTER TABLE ONLY public.production_calendar_days ADD CONSTRAINT production_calendar_days_pkey PRIMARY KEY (id)",
            "CREATE UNIQUE INDEX production_calendar_days_date_unique ON public.production_calendar_days USING btree (date)",

            <<<'SQL'
                CREATE TABLE public.employee_payroll_profiles (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    tax_residency character varying(16) DEFAULT 'resident' NOT NULL,
                    insurance_experience_months integer DEFAULT 0 NOT NULL,
                    district_coefficient_bps integer,
                    contribution_tariff_code character varying(32) DEFAULT 'default' NOT NULL,
                    monthly_ndfl_deduction bigint DEFAULT 0 NOT NULL,
                    regional_mrot_kopecks bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT employee_payroll_profiles_residency_check CHECK (tax_residency IN ('resident', 'non_resident')),
                    CONSTRAINT employee_payroll_profiles_experience_check CHECK (insurance_experience_months >= 0),
                    CONSTRAINT employee_payroll_profiles_coefficient_check CHECK (district_coefficient_bps IS NULL OR district_coefficient_bps > 0),
                    CONSTRAINT employee_payroll_profiles_deduction_check CHECK (monthly_ndfl_deduction >= 0),
                    CONSTRAINT employee_payroll_profiles_mrot_check CHECK (regional_mrot_kopecks IS NULL OR regional_mrot_kopecks >= 0)
                )
            SQL,
            "CREATE SEQUENCE public.employee_payroll_profiles_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employee_payroll_profiles_id_seq OWNED BY public.employee_payroll_profiles.id",
            "ALTER TABLE ONLY public.employee_payroll_profiles ALTER COLUMN id SET DEFAULT nextval('public.employee_payroll_profiles_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employee_payroll_profiles ADD CONSTRAINT employee_payroll_profiles_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employee_payroll_profiles ADD CONSTRAINT employee_payroll_profiles_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "CREATE UNIQUE INDEX employee_payroll_profiles_employee_id_unique ON public.employee_payroll_profiles USING btree (employee_id)",

            <<<'SQL'
                CREATE TABLE public.payroll_adjustments (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    period date NOT NULL,
                    kind character varying(16) NOT NULL,
                    amount bigint NOT NULL,
                    taxable boolean DEFAULT true NOT NULL,
                    contribution_base boolean DEFAULT true NOT NULL,
                    comment text,
                    author_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT payroll_adjustments_kind_check CHECK (kind IN ('bonus', 'deduction', 'other')),
                    CONSTRAINT payroll_adjustments_amount_check CHECK (amount > 0)
                )
            SQL,
            "CREATE SEQUENCE public.payroll_adjustments_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.payroll_adjustments_id_seq OWNED BY public.payroll_adjustments.id",
            "ALTER TABLE ONLY public.payroll_adjustments ALTER COLUMN id SET DEFAULT nextval('public.payroll_adjustments_id_seq'::regclass)",
            "ALTER TABLE ONLY public.payroll_adjustments ADD CONSTRAINT payroll_adjustments_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.payroll_adjustments ADD CONSTRAINT payroll_adjustments_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.payroll_adjustments ADD CONSTRAINT payroll_adjustments_fk_author FOREIGN KEY (author_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX payroll_adjustments_index_employee_period ON public.payroll_adjustments USING btree (employee_id, period)",

            "ALTER TABLE public.payroll_payments ADD COLUMN policy_id integer",
            "ALTER TABLE public.payroll_payments ADD COLUMN breakdown jsonb",
            "ALTER TABLE public.payroll_payments ADD COLUMN recalculated_at timestamp(0) without time zone",
            "ALTER TABLE ONLY public.payroll_payments ADD CONSTRAINT payroll_payments_fk_policy FOREIGN KEY (policy_id) REFERENCES public.payroll_policies(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX payroll_payments_index_policy_id ON public.payroll_payments USING btree (policy_id)",
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.payroll_payments_index_policy_id',
            'ALTER TABLE public.payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_fk_policy',
            'ALTER TABLE public.payroll_payments DROP COLUMN IF EXISTS recalculated_at',
            'ALTER TABLE public.payroll_payments DROP COLUMN IF EXISTS breakdown',
            'ALTER TABLE public.payroll_payments DROP COLUMN IF EXISTS policy_id',
            'DROP TABLE IF EXISTS public.payroll_adjustments CASCADE',
            'DROP TABLE IF EXISTS public.employee_payroll_profiles CASCADE',
            'DROP TABLE IF EXISTS public.production_calendar_days CASCADE',
            'DROP TABLE IF EXISTS public.payroll_policies CASCADE',
            'DROP SEQUENCE IF EXISTS public.payroll_adjustments_id_seq',
            'DROP SEQUENCE IF EXISTS public.employee_payroll_profiles_id_seq',
            'DROP SEQUENCE IF EXISTS public.production_calendar_days_id_seq',
            'DROP SEQUENCE IF EXISTS public.payroll_policies_id_seq',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
