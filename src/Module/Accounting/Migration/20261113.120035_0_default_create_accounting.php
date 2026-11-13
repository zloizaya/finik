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

namespace App\Module\Accounting\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Accounting: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateAccounting extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.accounting_entries (
                    id integer NOT NULL,
                    entry_date date NOT NULL,
                    description character varying(255) NOT NULL,
                    source_entity_type character varying(32),
                    source_entity_id bigint,
                    event_type character varying(32) NOT NULL,
                    deal_id bigint,
                    status character varying(16) DEFAULT 'draft'::character varying NOT NULL,
                    error_message text,
                    posted_at timestamp(0) without time zone,
                    reversal_of_id bigint,
                    created_by bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.accounting_entry_lines (
                    id integer NOT NULL,
                    entry_id bigint NOT NULL,
                    account_id bigint NOT NULL,
                    debit bigint DEFAULT 0 NOT NULL,
                    credit bigint DEFAULT 0 NOT NULL,
                    currency character varying(3) NOT NULL,
                    memo character varying(255),
                    counterparty_id bigint,
                    deal_id bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    CONSTRAINT accounting_entry_lines_debit_credit_check CHECK (((debit >= 0) AND (credit >= 0) AND ((debit > 0) OR (credit > 0)) AND (NOT ((debit > 0) AND (credit > 0)))))
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.accounting_periods (
                    id integer NOT NULL,
                    period character(7) NOT NULL,
                    status character varying(16) DEFAULT 'open'::character varying NOT NULL,
                    closed_at timestamp(0) without time zone,
                    closed_by bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.accounting_rules (
                    id integer NOT NULL,
                    event_type character varying(32) NOT NULL,
                    debit_account_id bigint NOT NULL,
                    credit_account_id bigint NOT NULL,
                    vat_account_id bigint,
                    vat_rate_bp integer,
                    apply_vat boolean DEFAULT false NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.chart_of_accounts (
                    id integer NOT NULL,
                    code character varying(16) NOT NULL,
                    name character varying(255) NOT NULL,
                    account_type character varying(16) NOT NULL,
                    parent_id bigint,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT chart_of_accounts_account_type_check CHECK (account_type IN ('asset', 'liability', 'equity', 'income', 'expense'))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.accounting_entries_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.accounting_entry_lines_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.accounting_periods_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.accounting_rules_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.chart_of_accounts_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.accounting_entries_id_seq OWNED BY public.accounting_entries.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.accounting_entry_lines_id_seq OWNED BY public.accounting_entry_lines.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.accounting_periods_id_seq OWNED BY public.accounting_periods.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.accounting_rules_id_seq OWNED BY public.accounting_rules.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.chart_of_accounts_id_seq OWNED BY public.chart_of_accounts.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entries ALTER COLUMN id SET DEFAULT nextval('public.accounting_entries_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entry_lines ALTER COLUMN id SET DEFAULT nextval('public.accounting_entry_lines_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_periods ALTER COLUMN id SET DEFAULT nextval('public.accounting_periods_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_rules ALTER COLUMN id SET DEFAULT nextval('public.accounting_rules_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.chart_of_accounts ALTER COLUMN id SET DEFAULT nextval('public.chart_of_accounts_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entries
                    ADD CONSTRAINT accounting_entries_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entry_lines
                    ADD CONSTRAINT accounting_entry_lines_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_periods
                    ADD CONSTRAINT accounting_periods_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_rules
                    ADD CONSTRAINT accounting_rules_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.chart_of_accounts
                    ADD CONSTRAINT chart_of_accounts_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entries
                    ADD CONSTRAINT accounting_entries_fk_created_by FOREIGN KEY (created_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entries
                    ADD CONSTRAINT accounting_entries_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entries
                    ADD CONSTRAINT accounting_entries_fk_reversal_of FOREIGN KEY (reversal_of_id) REFERENCES public.accounting_entries(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entry_lines
                    ADD CONSTRAINT accounting_entry_lines_fk_account FOREIGN KEY (account_id) REFERENCES public.chart_of_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entry_lines
                    ADD CONSTRAINT accounting_entry_lines_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entry_lines
                    ADD CONSTRAINT accounting_entry_lines_fk_currency FOREIGN KEY (currency) REFERENCES public.currencies(code) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entry_lines
                    ADD CONSTRAINT accounting_entry_lines_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_entry_lines
                    ADD CONSTRAINT accounting_entry_lines_fk_entry FOREIGN KEY (entry_id) REFERENCES public.accounting_entries(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_periods
                    ADD CONSTRAINT accounting_periods_fk_closed_by FOREIGN KEY (closed_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_rules
                    ADD CONSTRAINT accounting_rules_fk_credit_account FOREIGN KEY (credit_account_id) REFERENCES public.chart_of_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_rules
                    ADD CONSTRAINT accounting_rules_fk_debit_account FOREIGN KEY (debit_account_id) REFERENCES public.chart_of_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.accounting_rules
                    ADD CONSTRAINT accounting_rules_fk_vat_account FOREIGN KEY (vat_account_id) REFERENCES public.chart_of_accounts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.chart_of_accounts
                    ADD CONSTRAINT chart_of_accounts_fk_parent FOREIGN KEY (parent_id) REFERENCES public.chart_of_accounts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entries_index_created_by ON public.accounting_entries USING btree (created_by)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entries_index_deal_id ON public.accounting_entries USING btree (deal_id)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entries_index_entry_date ON public.accounting_entries USING btree (entry_date)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entries_index_reversal_of_id ON public.accounting_entries USING btree (reversal_of_id)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entries_index_status ON public.accounting_entries USING btree (status)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX accounting_entries_unique_source ON public.accounting_entries USING btree (source_entity_type, source_entity_id, event_type) WHERE ((source_entity_type IS NOT NULL) AND (source_entity_id IS NOT NULL))
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entry_lines_index_account_id ON public.accounting_entry_lines USING btree (account_id)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entry_lines_index_counterparty_id ON public.accounting_entry_lines USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entry_lines_index_currency ON public.accounting_entry_lines USING btree (currency)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entry_lines_index_deal_id ON public.accounting_entry_lines USING btree (deal_id)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_entry_lines_index_entry_id ON public.accounting_entry_lines USING btree (entry_id)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_periods_index_closed_by ON public.accounting_periods USING btree (closed_by)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX accounting_periods_unique_period ON public.accounting_periods USING btree (period)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_rules_index_credit_account_id ON public.accounting_rules USING btree (credit_account_id)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_rules_index_debit_account_id ON public.accounting_rules USING btree (debit_account_id)
            SQL,
            <<<'SQL'
                CREATE INDEX accounting_rules_index_vat_account_id ON public.accounting_rules USING btree (vat_account_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX accounting_rules_unique_event_type ON public.accounting_rules USING btree (event_type)
            SQL,
            <<<'SQL'
                CREATE INDEX chart_of_accounts_index_parent_id ON public.chart_of_accounts USING btree (parent_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX chart_of_accounts_unique_code ON public.chart_of_accounts USING btree (code)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.chart_of_accounts, public.accounting_rules, public.accounting_periods, public.accounting_entry_lines, public.accounting_entries CASCADE;
            SQL);
    }

}
