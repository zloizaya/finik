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
 * Модуль Payroll: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreatePayroll extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.employees (
                    id integer NOT NULL,
                    full_name character varying(255) NOT NULL,
                    "position" character varying(255) NOT NULL,
                    hire_date date NOT NULL,
                    termination_date date,
                    salary bigint NOT NULL,
                    currency character varying(3) NOT NULL,
                    payment_day integer DEFAULT 10 NOT NULL,
                    status character varying(16) DEFAULT 'active'::character varying NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    legal_entity_id bigint,
                    department_id bigint
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.payroll_payments (
                    id integer NOT NULL,
                    employee_id bigint NOT NULL,
                    period_start date NOT NULL,
                    period_end date NOT NULL,
                    gross_amount bigint NOT NULL,
                    ndfl bigint NOT NULL,
                    contributions bigint NOT NULL,
                    net_amount bigint NOT NULL,
                    currency character varying(3) NOT NULL,
                    status character varying(16) DEFAULT 'calculated'::character varying NOT NULL,
                    paid_at date,
                    wallet_id bigint,
                    transaction_id bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT payroll_payments_contributions_nonnegative_check CHECK ((contributions >= 0)),
                    CONSTRAINT payroll_payments_gross_amount_nonnegative_check CHECK ((gross_amount >= 0)),
                    CONSTRAINT payroll_payments_ndfl_nonnegative_check CHECK ((ndfl >= 0)),
                    CONSTRAINT payroll_payments_net_amount_nonnegative_check CHECK ((net_amount >= 0))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.employees_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.payroll_payments_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.employees_id_seq OWNED BY public.employees.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.payroll_payments_id_seq OWNED BY public.payroll_payments.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employees ALTER COLUMN id SET DEFAULT nextval('public.employees_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payroll_payments ALTER COLUMN id SET DEFAULT nextval('public.payroll_payments_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employees
                    ADD CONSTRAINT employees_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payroll_payments
                    ADD CONSTRAINT payroll_payments_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employees
                    ADD CONSTRAINT employees_fk_department FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employees
                    ADD CONSTRAINT employees_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payroll_payments
                    ADD CONSTRAINT fk_payroll_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payroll_payments
                    ADD CONSTRAINT fk_payroll_tx FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payroll_payments
                    ADD CONSTRAINT fk_payroll_wallet FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX "4ca023fa1fc6dbd2e46676f79b657319" ON public.payroll_payments USING btree (period_start, period_end)
            SQL,
            <<<'SQL'
                CREATE INDEX employees_index_department_id ON public.employees USING btree (department_id)
            SQL,
            <<<'SQL'
                CREATE INDEX employees_index_legal_entity_id ON public.employees USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payroll_payments_index_employee_id_6aca62eabd3e9 ON public.payroll_payments USING btree (employee_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payroll_payments_index_transaction_id_6aca62eadd92f ON public.payroll_payments USING btree (transaction_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payroll_payments_index_wallet_id_6aca62eacfd5d ON public.payroll_payments USING btree (wallet_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX payroll_unique_employee_period ON public.payroll_payments USING btree (employee_id, period_start, period_end)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.payroll_payments, public.employees CASCADE;
            SQL);
    }

}
