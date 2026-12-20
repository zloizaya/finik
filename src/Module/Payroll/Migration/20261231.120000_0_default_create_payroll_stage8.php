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
 * Этап 8: отпускные, пособия (информационные/работодателя), расчёт при
 * увольнении, исполнительные документы и журнал удержаний, налоговый регистр
 * НДФЛ и реестр выгрузок. payroll_payments получает additive-поля удержаний.
 */
class OrmDefaultCreatePayrollStage8 extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            "ALTER TABLE public.payroll_payments ADD COLUMN deduction_amount bigint DEFAULT 0 NOT NULL",
            "ALTER TABLE public.payroll_payments ADD COLUMN payable_amount bigint",
            "ALTER TABLE ONLY public.payroll_payments ADD CONSTRAINT payroll_payments_deduction_amount_check CHECK (deduction_amount >= 0)",
            "ALTER TABLE ONLY public.payroll_payments ADD CONSTRAINT payroll_payments_payable_amount_check CHECK (payable_amount IS NULL OR payable_amount >= 0)",

            <<<'SQL'
                CREATE TABLE public.vacation_calculations (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    hr_order_id integer,
                    absence_id integer,
                    policy_id integer,
                    start_date date NOT NULL,
                    end_date date NOT NULL,
                    days integer NOT NULL,
                    status character varying(16) DEFAULT 'draft' NOT NULL,
                    manual_earnings_kopecks bigint,
                    manual_average_daily_kopecks bigint,
                    average_earnings_kopecks bigint DEFAULT 0 NOT NULL,
                    average_daily_kopecks bigint DEFAULT 0 NOT NULL,
                    gross_amount bigint DEFAULT 0 NOT NULL,
                    ndfl bigint DEFAULT 0 NOT NULL,
                    contributions bigint DEFAULT 0 NOT NULL,
                    net_amount bigint DEFAULT 0 NOT NULL,
                    deduction_amount bigint DEFAULT 0 NOT NULL,
                    payable_amount bigint,
                    breakdown jsonb,
                    paid_at date,
                    wallet_id bigint,
                    transaction_id bigint,
                    created_by_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT vacation_calculations_status_check CHECK (status IN ('draft', 'approved', 'paid', 'cancelled')),
                    CONSTRAINT vacation_calculations_dates_check CHECK (start_date <= end_date),
                    CONSTRAINT vacation_calculations_days_check CHECK (days > 0),
                    CONSTRAINT vacation_calculations_manual_earnings_check CHECK (manual_earnings_kopecks IS NULL OR manual_earnings_kopecks >= 0),
                    CONSTRAINT vacation_calculations_manual_daily_check CHECK (manual_average_daily_kopecks IS NULL OR manual_average_daily_kopecks >= 0),
                    CONSTRAINT vacation_calculations_average_earnings_check CHECK (average_earnings_kopecks >= 0),
                    CONSTRAINT vacation_calculations_average_daily_check CHECK (average_daily_kopecks >= 0),
                    CONSTRAINT vacation_calculations_gross_check CHECK (gross_amount >= 0),
                    CONSTRAINT vacation_calculations_ndfl_check CHECK (ndfl >= 0),
                    CONSTRAINT vacation_calculations_contributions_check CHECK (contributions >= 0),
                    CONSTRAINT vacation_calculations_net_check CHECK (net_amount >= 0),
                    CONSTRAINT vacation_calculations_deduction_check CHECK (deduction_amount >= 0),
                    CONSTRAINT vacation_calculations_payable_check CHECK (payable_amount IS NULL OR payable_amount >= 0)
                )
            SQL,
            "CREATE SEQUENCE public.vacation_calculations_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.vacation_calculations_id_seq OWNED BY public.vacation_calculations.id",
            "ALTER TABLE ONLY public.vacation_calculations ALTER COLUMN id SET DEFAULT nextval('public.vacation_calculations_id_seq'::regclass)",
            "ALTER TABLE ONLY public.vacation_calculations ADD CONSTRAINT vacation_calculations_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.vacation_calculations ADD CONSTRAINT vacation_calculations_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.vacation_calculations ADD CONSTRAINT vacation_calculations_fk_hr_order FOREIGN KEY (hr_order_id) REFERENCES public.hr_orders(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.vacation_calculations ADD CONSTRAINT vacation_calculations_fk_absence FOREIGN KEY (absence_id) REFERENCES public.absences(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.vacation_calculations ADD CONSTRAINT vacation_calculations_fk_policy FOREIGN KEY (policy_id) REFERENCES public.payroll_policies(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.vacation_calculations ADD CONSTRAINT vacation_calculations_fk_wallet FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.vacation_calculations ADD CONSTRAINT vacation_calculations_fk_transaction FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.vacation_calculations ADD CONSTRAINT vacation_calculations_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX vacation_calculations_index_employee_dates ON public.vacation_calculations USING btree (employee_id, start_date, end_date)",
            "CREATE INDEX vacation_calculations_index_status ON public.vacation_calculations USING btree (status)",
            "CREATE INDEX vacation_calculations_index_hr_order_id ON public.vacation_calculations USING btree (hr_order_id)",
            "CREATE INDEX vacation_calculations_index_absence_id ON public.vacation_calculations USING btree (absence_id)",
            "CREATE INDEX vacation_calculations_index_policy_id ON public.vacation_calculations USING btree (policy_id)",

            <<<'SQL'
                CREATE TABLE public.employee_benefits (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    kind character varying(32) NOT NULL,
                    mode character varying(16) DEFAULT 'informational' NOT NULL,
                    start_date date NOT NULL,
                    end_date date,
                    maternity_case character varying(16),
                    child_order integer DEFAULT 1 NOT NULL,
                    days integer DEFAULT 0 NOT NULL,
                    status character varying(16) DEFAULT 'draft' NOT NULL,
                    policy_id integer,
                    manual_earnings_year1_kopecks bigint,
                    manual_earnings_year2_kopecks bigint,
                    manual_excluded_days integer,
                    manual_amount_kopecks bigint,
                    gross_amount bigint DEFAULT 0 NOT NULL,
                    informational_amount bigint DEFAULT 0 NOT NULL,
                    employer_amount bigint DEFAULT 0 NOT NULL,
                    ndfl bigint DEFAULT 0 NOT NULL,
                    contributions bigint DEFAULT 0 NOT NULL,
                    net_amount bigint DEFAULT 0 NOT NULL,
                    deduction_amount bigint DEFAULT 0 NOT NULL,
                    payable_amount bigint,
                    taxable_income bigint DEFAULT 0 NOT NULL,
                    breakdown jsonb,
                    paid_at date,
                    wallet_id bigint,
                    transaction_id bigint,
                    created_by_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT employee_benefits_kind_check CHECK (kind IN ('maternity', 'childcare')),
                    CONSTRAINT employee_benefits_mode_check CHECK (mode IN ('informational', 'employer_paid')),
                    CONSTRAINT employee_benefits_status_check CHECK (status IN ('draft', 'approved', 'paid', 'cancelled')),
                    CONSTRAINT employee_benefits_dates_check CHECK (end_date IS NULL OR start_date <= end_date),
                    CONSTRAINT employee_benefits_child_order_check CHECK (child_order >= 1),
                    CONSTRAINT employee_benefits_days_check CHECK (days >= 0),
                    CONSTRAINT employee_benefits_manual_year1_check CHECK (manual_earnings_year1_kopecks IS NULL OR manual_earnings_year1_kopecks >= 0),
                    CONSTRAINT employee_benefits_manual_year2_check CHECK (manual_earnings_year2_kopecks IS NULL OR manual_earnings_year2_kopecks >= 0),
                    CONSTRAINT employee_benefits_manual_excluded_check CHECK (manual_excluded_days IS NULL OR manual_excluded_days >= 0),
                    CONSTRAINT employee_benefits_manual_amount_check CHECK (manual_amount_kopecks IS NULL OR manual_amount_kopecks >= 0),
                    CONSTRAINT employee_benefits_gross_check CHECK (gross_amount >= 0),
                    CONSTRAINT employee_benefits_informational_check CHECK (informational_amount >= 0),
                    CONSTRAINT employee_benefits_employer_check CHECK (employer_amount >= 0),
                    CONSTRAINT employee_benefits_ndfl_check CHECK (ndfl >= 0),
                    CONSTRAINT employee_benefits_contributions_check CHECK (contributions >= 0),
                    CONSTRAINT employee_benefits_net_check CHECK (net_amount >= 0),
                    CONSTRAINT employee_benefits_deduction_check CHECK (deduction_amount >= 0),
                    CONSTRAINT employee_benefits_payable_check CHECK (payable_amount IS NULL OR payable_amount >= 0),
                    CONSTRAINT employee_benefits_taxable_check CHECK (taxable_income >= 0)
                )
            SQL,
            "CREATE SEQUENCE public.employee_benefits_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employee_benefits_id_seq OWNED BY public.employee_benefits.id",
            "ALTER TABLE ONLY public.employee_benefits ALTER COLUMN id SET DEFAULT nextval('public.employee_benefits_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employee_benefits ADD CONSTRAINT employee_benefits_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employee_benefits ADD CONSTRAINT employee_benefits_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.employee_benefits ADD CONSTRAINT employee_benefits_fk_policy FOREIGN KEY (policy_id) REFERENCES public.payroll_policies(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.employee_benefits ADD CONSTRAINT employee_benefits_fk_wallet FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.employee_benefits ADD CONSTRAINT employee_benefits_fk_transaction FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.employee_benefits ADD CONSTRAINT employee_benefits_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX employee_benefits_index_employee_dates ON public.employee_benefits USING btree (employee_id, start_date, end_date)",
            "CREATE INDEX employee_benefits_index_status ON public.employee_benefits USING btree (status)",
            "CREATE INDEX employee_benefits_index_kind ON public.employee_benefits USING btree (kind)",
            "CREATE INDEX employee_benefits_index_policy_id ON public.employee_benefits USING btree (policy_id)",

            <<<'SQL'
                CREATE TABLE public.benefit_accruals (
                    id integer NOT NULL,
                    benefit_id integer NOT NULL,
                    month_start date NOT NULL,
                    month_end date NOT NULL,
                    period_start date NOT NULL,
                    period_end date NOT NULL,
                    days integer DEFAULT 0 NOT NULL,
                    gross_amount bigint DEFAULT 0 NOT NULL,
                    ndfl bigint DEFAULT 0 NOT NULL,
                    contributions bigint DEFAULT 0 NOT NULL,
                    net_amount bigint DEFAULT 0 NOT NULL,
                    is_informational boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT benefit_accruals_days_check CHECK (days >= 0),
                    CONSTRAINT benefit_accruals_gross_check CHECK (gross_amount >= 0),
                    CONSTRAINT benefit_accruals_ndfl_check CHECK (ndfl >= 0),
                    CONSTRAINT benefit_accruals_contributions_check CHECK (contributions >= 0),
                    CONSTRAINT benefit_accruals_net_check CHECK (net_amount >= 0)
                )
            SQL,
            "CREATE SEQUENCE public.benefit_accruals_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.benefit_accruals_id_seq OWNED BY public.benefit_accruals.id",
            "ALTER TABLE ONLY public.benefit_accruals ALTER COLUMN id SET DEFAULT nextval('public.benefit_accruals_id_seq'::regclass)",
            "ALTER TABLE ONLY public.benefit_accruals ADD CONSTRAINT benefit_accruals_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.benefit_accruals ADD CONSTRAINT benefit_accruals_fk_benefit FOREIGN KEY (benefit_id) REFERENCES public.employee_benefits(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "CREATE INDEX benefit_accruals_index_benefit_id ON public.benefit_accruals USING btree (benefit_id)",

            <<<'SQL'
                CREATE TABLE public.severance_calculations (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    termination_hr_order_id integer,
                    contract_id integer,
                    termination_date date NOT NULL,
                    severance_days integer NOT NULL,
                    severance_multiplier_bps integer NOT NULL,
                    unused_vacation_days integer DEFAULT 0 NOT NULL,
                    status character varying(16) DEFAULT 'draft' NOT NULL,
                    policy_id integer,
                    average_earnings_kopecks bigint DEFAULT 0 NOT NULL,
                    average_daily_kopecks bigint DEFAULT 0 NOT NULL,
                    severance_amount bigint DEFAULT 0 NOT NULL,
                    vacation_compensation_amount bigint DEFAULT 0 NOT NULL,
                    exempt_amount bigint DEFAULT 0 NOT NULL,
                    taxable_amount bigint DEFAULT 0 NOT NULL,
                    gross_amount bigint DEFAULT 0 NOT NULL,
                    ndfl bigint DEFAULT 0 NOT NULL,
                    contributions bigint DEFAULT 0 NOT NULL,
                    net_amount bigint DEFAULT 0 NOT NULL,
                    deduction_amount bigint DEFAULT 0 NOT NULL,
                    payable_amount bigint,
                    breakdown jsonb,
                    paid_at date,
                    wallet_id bigint,
                    transaction_id bigint,
                    created_by_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT severance_calculations_status_check CHECK (status IN ('draft', 'approved', 'paid', 'cancelled')),
                    CONSTRAINT severance_calculations_days_check CHECK (severance_days > 0),
                    CONSTRAINT severance_calculations_multiplier_check CHECK (severance_multiplier_bps > 0),
                    CONSTRAINT severance_calculations_unused_check CHECK (unused_vacation_days >= 0),
                    CONSTRAINT severance_calculations_average_earnings_check CHECK (average_earnings_kopecks >= 0),
                    CONSTRAINT severance_calculations_average_daily_check CHECK (average_daily_kopecks >= 0),
                    CONSTRAINT severance_calculations_severance_check CHECK (severance_amount >= 0),
                    CONSTRAINT severance_calculations_vacation_check CHECK (vacation_compensation_amount >= 0),
                    CONSTRAINT severance_calculations_exempt_check CHECK (exempt_amount >= 0),
                    CONSTRAINT severance_calculations_taxable_check CHECK (taxable_amount >= 0),
                    CONSTRAINT severance_calculations_gross_check CHECK (gross_amount >= 0),
                    CONSTRAINT severance_calculations_ndfl_check CHECK (ndfl >= 0),
                    CONSTRAINT severance_calculations_contributions_check CHECK (contributions >= 0),
                    CONSTRAINT severance_calculations_net_check CHECK (net_amount >= 0),
                    CONSTRAINT severance_calculations_deduction_check CHECK (deduction_amount >= 0),
                    CONSTRAINT severance_calculations_payable_check CHECK (payable_amount IS NULL OR payable_amount >= 0)
                )
            SQL,
            "CREATE SEQUENCE public.severance_calculations_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.severance_calculations_id_seq OWNED BY public.severance_calculations.id",
            "ALTER TABLE ONLY public.severance_calculations ALTER COLUMN id SET DEFAULT nextval('public.severance_calculations_id_seq'::regclass)",
            "ALTER TABLE ONLY public.severance_calculations ADD CONSTRAINT severance_calculations_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.severance_calculations ADD CONSTRAINT severance_calculations_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.severance_calculations ADD CONSTRAINT severance_calculations_fk_hr_order FOREIGN KEY (termination_hr_order_id) REFERENCES public.hr_orders(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.severance_calculations ADD CONSTRAINT severance_calculations_fk_contract FOREIGN KEY (contract_id) REFERENCES public.employment_contracts(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.severance_calculations ADD CONSTRAINT severance_calculations_fk_policy FOREIGN KEY (policy_id) REFERENCES public.payroll_policies(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.severance_calculations ADD CONSTRAINT severance_calculations_fk_wallet FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.severance_calculations ADD CONSTRAINT severance_calculations_fk_transaction FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.severance_calculations ADD CONSTRAINT severance_calculations_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX severance_calculations_index_employee_date ON public.severance_calculations USING btree (employee_id, termination_date)",
            "CREATE INDEX severance_calculations_index_status ON public.severance_calculations USING btree (status)",
            "CREATE INDEX severance_calculations_index_hr_order_id ON public.severance_calculations USING btree (termination_hr_order_id)",
            "CREATE INDEX severance_calculations_index_contract_id ON public.severance_calculations USING btree (contract_id)",
            "CREATE INDEX severance_calculations_index_policy_id ON public.severance_calculations USING btree (policy_id)",

            <<<'SQL'
                CREATE TABLE public.enforcement_documents (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    kind character varying(16) NOT NULL,
                    recipient character varying(255) NOT NULL,
                    basis_document character varying(255) NOT NULL,
                    percent_bps integer,
                    fixed_amount_kopecks bigint,
                    period_start date NOT NULL,
                    period_end date,
                    max_withholding_bps integer,
                    priority integer DEFAULT 100 NOT NULL,
                    scan_attachment_id integer,
                    status character varying(16) DEFAULT 'active' NOT NULL,
                    created_by_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT enforcement_documents_kind_check CHECK (kind IN ('alimony', 'writ', 'other')),
                    CONSTRAINT enforcement_documents_status_check CHECK (status IN ('active', 'suspended', 'closed', 'cancelled')),
                    CONSTRAINT enforcement_documents_amount_check CHECK ((percent_bps IS NOT NULL) <> (fixed_amount_kopecks IS NOT NULL)),
                    CONSTRAINT enforcement_documents_percent_check CHECK (percent_bps IS NULL OR (percent_bps >= 1 AND percent_bps <= 10000)),
                    CONSTRAINT enforcement_documents_fixed_check CHECK (fixed_amount_kopecks IS NULL OR fixed_amount_kopecks >= 1),
                    CONSTRAINT enforcement_documents_max_withholding_check CHECK (max_withholding_bps IS NULL OR (max_withholding_bps >= 1 AND max_withholding_bps <= 10000)),
                    CONSTRAINT enforcement_documents_period_check CHECK (period_end IS NULL OR period_end >= period_start),
                    CONSTRAINT enforcement_documents_priority_check CHECK (priority >= 1)
                )
            SQL,
            "CREATE SEQUENCE public.enforcement_documents_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.enforcement_documents_id_seq OWNED BY public.enforcement_documents.id",
            "ALTER TABLE ONLY public.enforcement_documents ALTER COLUMN id SET DEFAULT nextval('public.enforcement_documents_id_seq'::regclass)",
            "ALTER TABLE ONLY public.enforcement_documents ADD CONSTRAINT enforcement_documents_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.enforcement_documents ADD CONSTRAINT enforcement_documents_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.enforcement_documents ADD CONSTRAINT enforcement_documents_fk_scan FOREIGN KEY (scan_attachment_id) REFERENCES public.attachments(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.enforcement_documents ADD CONSTRAINT enforcement_documents_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX enforcement_documents_index_employee_status ON public.enforcement_documents USING btree (employee_id, status)",
            "CREATE INDEX enforcement_documents_index_scan_attachment_id ON public.enforcement_documents USING btree (scan_attachment_id)",

            <<<'SQL'
                CREATE TABLE public.enforcement_withholdings (
                    id integer NOT NULL,
                    document_id integer NOT NULL,
                    employee_id integer NOT NULL,
                    source_type character varying(32) NOT NULL,
                    source_id integer NOT NULL,
                    accrual_date date NOT NULL,
                    base_amount bigint DEFAULT 0 NOT NULL,
                    claimed_amount bigint DEFAULT 0 NOT NULL,
                    withheld_amount bigint DEFAULT 0 NOT NULL,
                    transferred_amount bigint DEFAULT 0 NOT NULL,
                    arrears_before bigint DEFAULT 0 NOT NULL,
                    arrears_after bigint DEFAULT 0 NOT NULL,
                    priority integer DEFAULT 100 NOT NULL,
                    status character varying(16) DEFAULT 'withheld' NOT NULL,
                    transferred_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT enforcement_withholdings_status_check CHECK (status IN ('withheld', 'transferred', 'cancelled')),
                    CONSTRAINT enforcement_withholdings_base_check CHECK (base_amount >= 0),
                    CONSTRAINT enforcement_withholdings_claimed_check CHECK (claimed_amount >= 0),
                    CONSTRAINT enforcement_withholdings_withheld_check CHECK (withheld_amount >= 0),
                    CONSTRAINT enforcement_withholdings_transferred_check CHECK (transferred_amount >= 0),
                    CONSTRAINT enforcement_withholdings_arrears_before_check CHECK (arrears_before >= 0),
                    CONSTRAINT enforcement_withholdings_arrears_after_check CHECK (arrears_after >= 0),
                    CONSTRAINT enforcement_withholdings_priority_check CHECK (priority >= 1)
                )
            SQL,
            "CREATE SEQUENCE public.enforcement_withholdings_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.enforcement_withholdings_id_seq OWNED BY public.enforcement_withholdings.id",
            "ALTER TABLE ONLY public.enforcement_withholdings ALTER COLUMN id SET DEFAULT nextval('public.enforcement_withholdings_id_seq'::regclass)",
            "ALTER TABLE ONLY public.enforcement_withholdings ADD CONSTRAINT enforcement_withholdings_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.enforcement_withholdings ADD CONSTRAINT enforcement_withholdings_fk_document FOREIGN KEY (document_id) REFERENCES public.enforcement_documents(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.enforcement_withholdings ADD CONSTRAINT enforcement_withholdings_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "CREATE INDEX enforcement_withholdings_index_document_id ON public.enforcement_withholdings USING btree (document_id)",
            "CREATE INDEX enforcement_withholdings_index_employee_id ON public.enforcement_withholdings USING btree (employee_id)",
            "CREATE INDEX enforcement_withholdings_index_source ON public.enforcement_withholdings USING btree (source_type, source_id)",
            "CREATE INDEX enforcement_withholdings_index_accrual_date ON public.enforcement_withholdings USING btree (accrual_date)",
            "CREATE INDEX enforcement_withholdings_index_status ON public.enforcement_withholdings USING btree (status)",

            <<<'SQL'
                CREATE TABLE public.payroll_income_entries (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    source_type character varying(32) NOT NULL,
                    source_id integer NOT NULL,
                    income_code character varying(16) NOT NULL,
                    period date NOT NULL,
                    income_date date NOT NULL,
                    payment_date date,
                    amount_kopecks bigint DEFAULT 0 NOT NULL,
                    deduction_kopecks bigint DEFAULT 0 NOT NULL,
                    taxable_base_kopecks bigint DEFAULT 0 NOT NULL,
                    tax_assessed_kopecks bigint DEFAULT 0 NOT NULL,
                    tax_withheld_kopecks bigint DEFAULT 0 NOT NULL,
                    rate_bps integer DEFAULT 1300 NOT NULL,
                    source_status character varying(16) DEFAULT 'calculated' NOT NULL,
                    legacy boolean DEFAULT false NOT NULL,
                    meta jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT payroll_income_entries_amount_check CHECK (amount_kopecks >= 0),
                    CONSTRAINT payroll_income_entries_deduction_check CHECK (deduction_kopecks >= 0),
                    CONSTRAINT payroll_income_entries_base_check CHECK (taxable_base_kopecks >= 0),
                    CONSTRAINT payroll_income_entries_assessed_check CHECK (tax_assessed_kopecks >= 0),
                    CONSTRAINT payroll_income_entries_withheld_check CHECK (tax_withheld_kopecks >= 0),
                    CONSTRAINT payroll_income_entries_rate_check CHECK (rate_bps >= 0 AND rate_bps <= 10000)
                )
            SQL,
            "CREATE SEQUENCE public.payroll_income_entries_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.payroll_income_entries_id_seq OWNED BY public.payroll_income_entries.id",
            "ALTER TABLE ONLY public.payroll_income_entries ALTER COLUMN id SET DEFAULT nextval('public.payroll_income_entries_id_seq'::regclass)",
            "ALTER TABLE ONLY public.payroll_income_entries ADD CONSTRAINT payroll_income_entries_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.payroll_income_entries ADD CONSTRAINT payroll_income_entries_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "CREATE UNIQUE INDEX payroll_income_entries_unique_source_code ON public.payroll_income_entries USING btree (source_type, source_id, income_code)",
            "CREATE INDEX payroll_income_entries_index_employee_year ON public.payroll_income_entries USING btree (employee_id, income_date)",
            "CREATE INDEX payroll_income_entries_index_income_date ON public.payroll_income_entries USING btree (income_date)",
            "CREATE INDEX payroll_income_entries_index_source ON public.payroll_income_entries USING btree (source_type, source_id)",

            <<<'SQL'
                CREATE TABLE public.payroll_report_exports (
                    id integer NOT NULL,
                    report_type character varying(32) NOT NULL,
                    year integer NOT NULL,
                    quarter integer,
                    employee_id integer,
                    params jsonb,
                    attachment_id integer,
                    file_name character varying(255) NOT NULL,
                    mime_type character varying(64) NOT NULL,
                    size integer DEFAULT 0 NOT NULL,
                    created_by_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    CONSTRAINT payroll_report_exports_year_check CHECK (year >= 2000 AND year <= 2200),
                    CONSTRAINT payroll_report_exports_size_check CHECK (size >= 0)
                )
            SQL,
            "CREATE SEQUENCE public.payroll_report_exports_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.payroll_report_exports_id_seq OWNED BY public.payroll_report_exports.id",
            "ALTER TABLE ONLY public.payroll_report_exports ALTER COLUMN id SET DEFAULT nextval('public.payroll_report_exports_id_seq'::regclass)",
            "ALTER TABLE ONLY public.payroll_report_exports ADD CONSTRAINT payroll_report_exports_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.payroll_report_exports ADD CONSTRAINT payroll_report_exports_fk_attachment FOREIGN KEY (attachment_id) REFERENCES public.attachments(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.payroll_report_exports ADD CONSTRAINT payroll_report_exports_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.payroll_report_exports ADD CONSTRAINT payroll_report_exports_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX payroll_report_exports_index_report_type_year ON public.payroll_report_exports USING btree (report_type, year)",
            "CREATE INDEX payroll_report_exports_index_attachment_id ON public.payroll_report_exports USING btree (attachment_id)",
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.payroll_report_exports CASCADE',
            'DROP TABLE IF EXISTS public.payroll_income_entries CASCADE',
            'DROP TABLE IF EXISTS public.enforcement_withholdings CASCADE',
            'DROP TABLE IF EXISTS public.enforcement_documents CASCADE',
            'DROP TABLE IF EXISTS public.severance_calculations CASCADE',
            'DROP TABLE IF EXISTS public.benefit_accruals CASCADE',
            'DROP TABLE IF EXISTS public.employee_benefits CASCADE',
            'DROP TABLE IF EXISTS public.vacation_calculations CASCADE',
            'DROP SEQUENCE IF EXISTS public.payroll_report_exports_id_seq',
            'DROP SEQUENCE IF EXISTS public.payroll_income_entries_id_seq',
            'DROP SEQUENCE IF EXISTS public.enforcement_withholdings_id_seq',
            'DROP SEQUENCE IF EXISTS public.enforcement_documents_id_seq',
            'DROP SEQUENCE IF EXISTS public.severance_calculations_id_seq',
            'DROP SEQUENCE IF EXISTS public.benefit_accruals_id_seq',
            'DROP SEQUENCE IF EXISTS public.employee_benefits_id_seq',
            'DROP SEQUENCE IF EXISTS public.vacation_calculations_id_seq',
            'ALTER TABLE public.payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_payable_amount_check',
            'ALTER TABLE public.payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_deduction_amount_check',
            'ALTER TABLE public.payroll_payments DROP COLUMN IF EXISTS payable_amount',
            'ALTER TABLE public.payroll_payments DROP COLUMN IF EXISTS deduction_amount',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
