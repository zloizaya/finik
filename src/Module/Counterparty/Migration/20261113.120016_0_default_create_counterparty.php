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

namespace App\Module\Counterparty\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Counterparty: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateCounterparty extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.counterparties (
                    created_at timestamp(0) without time zone DEFAULT now() NOT NULL,
                    updated_at timestamp(0) without time zone,
                    id integer NOT NULL,
                    external_id character varying(255),
                    name character varying(500),
                    inn character varying(32),
                    kpp character varying(32),
                    ogrn character varying(32),
                    account_number character varying(50),
                    bank_name character varying(255),
                    bik character varying(32),
                    correspondent_account character varying(32),
                    raw_payload text,
                    synced_at timestamp(0) without time zone,
                    is_customer boolean DEFAULT false NOT NULL,
                    is_supplier boolean DEFAULT false NOT NULL,
                    credit_limit bigint,
                    payment_term_days integer,
                    notes text,
                    deleted_at timestamp(0) without time zone,
                    legal_entity_id bigint,
                    email character varying(255),
                    phone character varying(32),
                    okved character varying(20),
                    legal_address character varying(500),
                    actual_address character varying(500),
                    director_name character varying(255),
                    status character varying(16) DEFAULT 'active'::character varying NOT NULL,
                    dadata_synced_at timestamp(0) without time zone,
                    dadata_payload jsonb,
                    merged_into_id bigint,
                    responsible_user_id bigint,
                    is_available_for_all boolean DEFAULT true NOT NULL,
                    CONSTRAINT counterparties_inn_format_check CHECK (((inn IS NULL) OR ((inn)::text ~ '^([0-9]{10}|[0-9]{12})$'::text))),
                    CONSTRAINT counterparties_kpp_format_check CHECK (((kpp IS NULL) OR ((kpp)::text ~ '^[0-9]{9}$'::text))),
                    CONSTRAINT counterparties_ogrn_format_check CHECK (((ogrn IS NULL) OR ((ogrn)::text ~ '^([0-9]{13}|[0-9]{15})$'::text))),
                    CONSTRAINT counterparties_status_check CHECK (status IN ('active', 'liquidating', 'liquidated', 'bankrupt'))
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.counterparty_merge_log (
                    id integer NOT NULL,
                    canonical_id bigint NOT NULL,
                    merged_id bigint NOT NULL,
                    merged_payload jsonb,
                    merged_by bigint,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.counterparties_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.counterparty_merge_log_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.counterparties_id_seq OWNED BY public.counterparties.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.counterparty_merge_log_id_seq OWNED BY public.counterparty_merge_log.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparties ALTER COLUMN id SET DEFAULT nextval('public.counterparties_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparty_merge_log ALTER COLUMN id SET DEFAULT nextval('public.counterparty_merge_log_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparties
                    ADD CONSTRAINT counterparties_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparty_merge_log
                    ADD CONSTRAINT counterparty_merge_log_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparties
                    ADD CONSTRAINT counterparties_fk_responsible_user FOREIGN KEY (responsible_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparties
                    ADD CONSTRAINT counterparties_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparties
                    ADD CONSTRAINT counterparties_merged_into_id_foreign FOREIGN KEY (merged_into_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparty_merge_log
                    ADD CONSTRAINT counterparty_merge_log_canonical_id_foreign FOREIGN KEY (canonical_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparty_merge_log
                    ADD CONSTRAINT counterparty_merge_log_merged_by_foreign FOREIGN KEY (merged_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparty_merge_log
                    ADD CONSTRAINT counterparty_merge_log_merged_id_foreign FOREIGN KEY (merged_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX counterparties_index_external_id ON public.counterparties USING btree (external_id)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparties_index_inn ON public.counterparties USING btree (inn)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparties_index_legal_entity_id ON public.counterparties USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparties_index_merged_into_id ON public.counterparties USING btree (merged_into_id)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparties_index_name ON public.counterparties USING btree (name)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparties_index_ogrn ON public.counterparties USING btree (ogrn)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparties_index_responsible_user_id_6af5dda6e3f9b ON public.counterparties USING btree (responsible_user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparties_index_status ON public.counterparties USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparty_merge_log_index_canonical_id_6aedeabdda9f5 ON public.counterparty_merge_log USING btree (canonical_id)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparty_merge_log_index_merged_by_6aedeabde93ef ON public.counterparty_merge_log USING btree (merged_by)
            SQL,
            <<<'SQL'
                CREATE INDEX counterparty_merge_log_index_merged_id_6aedeabddaa1b ON public.counterparty_merge_log USING btree (merged_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_counterparties_email ON public.counterparties USING btree (email)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.counterparty_merge_log, public.counterparties CASCADE;
            SQL);
    }

}
