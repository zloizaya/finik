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

namespace App\Module\Attachment\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Attachment: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateAttachment extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.attachments (
                    id integer NOT NULL,
                    entity_type character varying(64) NOT NULL,
                    entity_id character varying(64) NOT NULL,
                    file_name character varying(255) NOT NULL,
                    mime_type character varying(128) NOT NULL,
                    size integer NOT NULL,
                    storage_path character varying(512) NOT NULL,
                    uploaded_by character varying(64) NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.attachments_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.attachments_id_seq OWNED BY public.attachments.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.attachments ALTER COLUMN id SET DEFAULT nextval('public.attachments_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.attachments
                    ADD CONSTRAINT attachments_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE INDEX attachments_index_created_at ON public.attachments USING btree (created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX attachments_index_entity ON public.attachments USING btree (entity_type, entity_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.attachments CASCADE;
            SQL);
    }

}
