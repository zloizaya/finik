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

namespace App\Module\Import\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Import: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateImport extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.import_row_fingerprints (
                    id integer NOT NULL,
                    fingerprint character varying(64) NOT NULL,
                    session_id integer,
                    transaction_id bigint,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.import_sessions (
                    id integer NOT NULL,
                    file_name character varying(255) NOT NULL,
                    size integer NOT NULL,
                    storage_path character varying(512) NOT NULL,
                    columns json NOT NULL,
                    suggested_mapping json NOT NULL,
                    status character varying(16) DEFAULT 'previewed'::character varying NOT NULL,
                    imported_count integer DEFAULT 0 NOT NULL,
                    skipped_count integer DEFAULT 0 NOT NULL,
                    errors json NOT NULL,
                    created_by character varying(64) NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    committed_at timestamp(0) without time zone,
                    skipped_duplicates_count integer DEFAULT 0 NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.import_row_fingerprints_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.import_sessions_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.import_row_fingerprints_id_seq OWNED BY public.import_row_fingerprints.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.import_sessions_id_seq OWNED BY public.import_sessions.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.import_row_fingerprints ALTER COLUMN id SET DEFAULT nextval('public.import_row_fingerprints_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.import_sessions ALTER COLUMN id SET DEFAULT nextval('public.import_sessions_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.import_row_fingerprints
                    ADD CONSTRAINT import_row_fingerprints_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.import_sessions
                    ADD CONSTRAINT import_sessions_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.import_row_fingerprints
                    ADD CONSTRAINT import_row_fingerprints_foreign_session_id FOREIGN KEY (session_id) REFERENCES public.import_sessions(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.import_row_fingerprints
                    ADD CONSTRAINT import_row_fingerprints_foreign_transaction_id FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX "6fbb1ff6dd921f8d29f93fecc5b86062" ON public.import_row_fingerprints USING btree (transaction_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX import_row_fingerprints_index_fingerprint ON public.import_row_fingerprints USING btree (fingerprint)
            SQL,
            <<<'SQL'
                CREATE INDEX import_row_fingerprints_index_session_id_6acfb8e70d190 ON public.import_row_fingerprints USING btree (session_id)
            SQL,
            <<<'SQL'
                CREATE INDEX import_sessions_index_created_at ON public.import_sessions USING btree (created_at)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.import_sessions, public.import_row_fingerprints CASCADE;
            SQL);
    }

}
