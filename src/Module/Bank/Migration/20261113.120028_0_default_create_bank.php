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

namespace App\Module\Bank\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Bank: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateBank extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.bank_connections (
                    created_at timestamp(0) without time zone DEFAULT now() NOT NULL,
                    updated_at timestamp(0) without time zone,
                    id integer NOT NULL,
                    provider_code character varying(32) NOT NULL,
                    wallet_id integer NOT NULL,
                    external_account_number character varying(32) NOT NULL,
                    display_name character varying(255),
                    is_active boolean NOT NULL,
                    credentials_encrypted text
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.bank_statement_imports (
                    id integer NOT NULL,
                    bank_connection_id integer NOT NULL,
                    external_operation_id character varying(255) NOT NULL,
                    finik_transaction_id bigint,
                    imported_at timestamp(0) without time zone DEFAULT now() NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.bank_sync_logs (
                    id integer NOT NULL,
                    bank_connection_id integer NOT NULL,
                    sync_type character varying(32) NOT NULL,
                    status character varying(16) NOT NULL,
                    from_date date,
                    to_date date,
                    operations_count integer NOT NULL,
                    error_message text,
                    created_at timestamp(0) without time zone DEFAULT now() NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bank_connections_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bank_statement_imports_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bank_sync_logs_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bank_connections_id_seq OWNED BY public.bank_connections.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bank_statement_imports_id_seq OWNED BY public.bank_statement_imports.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bank_sync_logs_id_seq OWNED BY public.bank_sync_logs.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_connections ALTER COLUMN id SET DEFAULT nextval('public.bank_connections_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_statement_imports ALTER COLUMN id SET DEFAULT nextval('public.bank_statement_imports_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_sync_logs ALTER COLUMN id SET DEFAULT nextval('public.bank_sync_logs_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_connections
                    ADD CONSTRAINT bank_connections_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_statement_imports
                    ADD CONSTRAINT bank_statement_imports_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_sync_logs
                    ADD CONSTRAINT bank_sync_logs_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_connections
                    ADD CONSTRAINT bank_connections_foreign_wallet_id FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_statement_imports
                    ADD CONSTRAINT bank_statement_imports_foreign_connection_id FOREIGN KEY (bank_connection_id) REFERENCES public.bank_connections(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_statement_imports
                    ADD CONSTRAINT bank_statement_imports_foreign_finik_transaction_id FOREIGN KEY (finik_transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bank_sync_logs
                    ADD CONSTRAINT bank_sync_logs_foreign_connection_id FOREIGN KEY (bank_connection_id) REFERENCES public.bank_connections(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX bank_connections_index_provider_account ON public.bank_connections USING btree (provider_code, external_account_number)
            SQL,
            <<<'SQL'
                CREATE INDEX bank_connections_index_wallet_id ON public.bank_connections USING btree (wallet_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bank_statement_imports_index_connection_id ON public.bank_statement_imports USING btree (bank_connection_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bank_statement_imports_index_finik_transaction_id ON public.bank_statement_imports USING btree (finik_transaction_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX bank_statement_imports_index_uniq ON public.bank_statement_imports USING btree (bank_connection_id, external_operation_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bank_sync_logs_index_connection_id ON public.bank_sync_logs USING btree (bank_connection_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.bank_sync_logs, public.bank_statement_imports, public.bank_connections CASCADE;
            SQL);
    }

}
