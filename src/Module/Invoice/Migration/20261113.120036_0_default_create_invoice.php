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

namespace App\Module\Invoice\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Invoice: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateInvoice extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.invoice_payments (
                    id integer NOT NULL,
                    invoice_id bigint NOT NULL,
                    transaction_id bigint NOT NULL,
                    amount bigint NOT NULL,
                    paid_at date NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.invoices (
                    id integer NOT NULL,
                    number character varying(64) NOT NULL,
                    issued_at date NOT NULL,
                    due_at date,
                    amount bigint NOT NULL,
                    paid_amount bigint DEFAULT 0 NOT NULL,
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    status character varying(16) DEFAULT 'draft'::character varying NOT NULL,
                    kind character varying(16) NOT NULL,
                    counterparty_id bigint NOT NULL,
                    contract_id bigint,
                    description text,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    project_id bigint,
                    legal_entity_id bigint,
                    department_id bigint,
                    deal_id bigint,
                    CONSTRAINT invoices_amount_nonnegative_check CHECK ((amount >= 0)),
                    CONSTRAINT invoices_paid_amount_nonnegative_check CHECK ((paid_amount >= 0))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.invoice_payments_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.invoices_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.invoice_payments_id_seq OWNED BY public.invoice_payments.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.invoices_id_seq OWNED BY public.invoices.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoice_payments ALTER COLUMN id SET DEFAULT nextval('public.invoice_payments_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoices ALTER COLUMN id SET DEFAULT nextval('public.invoices_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoice_payments
                    ADD CONSTRAINT invoice_payments_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoices
                    ADD CONSTRAINT invoices_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoice_payments
                    ADD CONSTRAINT invoice_payments_foreign_invoice_id FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoice_payments
                    ADD CONSTRAINT invoice_payments_foreign_transaction_id FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoices
                    ADD CONSTRAINT invoices_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoices
                    ADD CONSTRAINT invoices_fk_department FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoices
                    ADD CONSTRAINT invoices_foreign_contract_id FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoices
                    ADD CONSTRAINT invoices_foreign_counterparty_id FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoices
                    ADD CONSTRAINT invoices_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.invoices
                    ADD CONSTRAINT invoices_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX invoice_payments_index_invoice_id ON public.invoice_payments USING btree (invoice_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX invoice_payments_index_invoice_transaction ON public.invoice_payments USING btree (invoice_id, transaction_id)
            SQL,
            <<<'SQL'
                CREATE INDEX invoice_payments_index_transaction_id ON public.invoice_payments USING btree (transaction_id)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_contract_id ON public.invoices USING btree (contract_id)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_counterparty_id ON public.invoices USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX invoices_index_counterparty_number ON public.invoices USING btree (counterparty_id, number)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_counterparty_status ON public.invoices USING btree (counterparty_id, status)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_deal_id ON public.invoices USING btree (deal_id)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_department_id ON public.invoices USING btree (department_id)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_legal_entity_id ON public.invoices USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_project_id ON public.invoices USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_status ON public.invoices USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX invoices_index_status_due_at ON public.invoices USING btree (status, due_at)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.invoices, public.invoice_payments CASCADE;
            SQL);
    }

}
