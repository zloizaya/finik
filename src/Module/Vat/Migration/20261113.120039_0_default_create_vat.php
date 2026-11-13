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

namespace App\Module\Vat\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Vat: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateVat extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.vat_invoices (
                    id integer NOT NULL,
                    number character varying(64) NOT NULL,
                    issued_at date NOT NULL,
                    kind character varying(16) NOT NULL,
                    status character varying(16) DEFAULT 'draft'::character varying NOT NULL,
                    counterparty_id bigint NOT NULL,
                    contract_id bigint,
                    invoice_id bigint,
                    net_amount bigint NOT NULL,
                    vat_amount bigint NOT NULL,
                    gross_amount bigint NOT NULL,
                    vat_rate integer NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.vat_invoices_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.vat_invoices_id_seq OWNED BY public.vat_invoices.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.vat_invoices ALTER COLUMN id SET DEFAULT nextval('public.vat_invoices_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.vat_invoices
                    ADD CONSTRAINT vat_invoices_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.vat_invoices
                    ADD CONSTRAINT vat_invoices_foreign_contract_id FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.vat_invoices
                    ADD CONSTRAINT vat_invoices_foreign_counterparty_id FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.vat_invoices
                    ADD CONSTRAINT vat_invoices_foreign_invoice_id FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX vat_invoices_index_contract_id ON public.vat_invoices USING btree (contract_id)
            SQL,
            <<<'SQL'
                CREATE INDEX vat_invoices_index_counterparty_id ON public.vat_invoices USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX vat_invoices_index_invoice_id ON public.vat_invoices USING btree (invoice_id)
            SQL,
            <<<'SQL'
                CREATE INDEX vat_invoices_index_kind_issued_at ON public.vat_invoices USING btree (kind, issued_at)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX vat_invoices_index_number ON public.vat_invoices USING btree (number)
            SQL,
            <<<'SQL'
                CREATE INDEX vat_invoices_index_status ON public.vat_invoices USING btree (status)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.vat_invoices CASCADE;
            SQL);
    }

}
