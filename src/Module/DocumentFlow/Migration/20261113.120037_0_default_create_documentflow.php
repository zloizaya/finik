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

namespace App\Module\DocumentFlow\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль DocumentFlow: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateDocumentFlow extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.document_requirements (
                    id integer NOT NULL,
                    kind character varying(16) NOT NULL,
                    field character varying(32) NOT NULL,
                    label character varying(255) NOT NULL,
                    is_required boolean DEFAULT true NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.documents (
                    id integer NOT NULL,
                    number character varying(64) NOT NULL,
                    kind character varying(16) NOT NULL,
                    status character varying(16) DEFAULT 'draft'::character varying NOT NULL,
                    issued_at date NOT NULL,
                    counterparty_id bigint,
                    contract_id bigint,
                    invoice_id bigint,
                    project_id bigint,
                    legal_entity_id bigint,
                    amount bigint,
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    title character varying(255),
                    description text,
                    extra jsonb,
                    signatures jsonb,
                    source_entity_type character varying(32),
                    source_entity_id bigint,
                    created_by bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    archived_at timestamp(0) without time zone,
                    archive_reason character varying(255)
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.document_requirements_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.documents_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.document_requirements_id_seq OWNED BY public.document_requirements.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.documents_id_seq OWNED BY public.documents.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.document_requirements ALTER COLUMN id SET DEFAULT nextval('public.document_requirements_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.documents ALTER COLUMN id SET DEFAULT nextval('public.documents_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.document_requirements
                    ADD CONSTRAINT document_requirements_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.documents
                    ADD CONSTRAINT documents_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.documents
                    ADD CONSTRAINT documents_fk_contract FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.documents
                    ADD CONSTRAINT documents_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.documents
                    ADD CONSTRAINT documents_fk_created_by FOREIGN KEY (created_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.documents
                    ADD CONSTRAINT documents_fk_invoice FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.documents
                    ADD CONSTRAINT documents_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.documents
                    ADD CONSTRAINT documents_fk_project FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX document_requirements_unique ON public.document_requirements USING btree (kind, field)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_archived_at ON public.documents USING btree (archived_at)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_contract_id_6aedeabe6d6dd ON public.documents USING btree (contract_id)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_counterparty_id_6aedeabe61796 ON public.documents USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_counterparty_issued ON public.documents USING btree (counterparty_id, issued_at)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_created_by_6aedeabe975e0 ON public.documents USING btree (created_by)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_invoice_id_6aedeabe7a56c ON public.documents USING btree (invoice_id)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_kind_status ON public.documents USING btree (kind, status)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_legal_entity_id ON public.documents USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX documents_index_project_id ON public.documents USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX documents_kind_number_counterparty_unique ON public.documents USING btree (kind, number, COALESCE(counterparty_id, (0)::bigint)) WHERE ((number)::text <> ''::text)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.documents, public.document_requirements CASCADE;
            SQL);
    }

}
