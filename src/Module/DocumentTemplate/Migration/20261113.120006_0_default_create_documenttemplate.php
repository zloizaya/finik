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

namespace App\Module\DocumentTemplate\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль DocumentTemplate: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateDocumentTemplate extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.document_templates (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    document_type character varying(32) NOT NULL,
                    file_name character varying(255) NOT NULL,
                    mime_type character varying(128) NOT NULL,
                    size integer NOT NULL,
                    storage_path character varying(512) NOT NULL,
                    is_active boolean DEFAULT false NOT NULL,
                    uploaded_by character varying(64) NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.document_templates_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.document_templates_id_seq OWNED BY public.document_templates.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.document_templates ALTER COLUMN id SET DEFAULT nextval('public.document_templates_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.document_templates
                    ADD CONSTRAINT document_templates_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE INDEX document_templates_index_created_at ON public.document_templates USING btree (created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX document_templates_index_type_active ON public.document_templates USING btree (document_type, is_active)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.document_templates CASCADE;
            SQL);
    }

}
