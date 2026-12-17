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

namespace App\Module\Imbox\Migration;

use Cycle\Migrations\Migration;

/**
 * Вложения сообщений Imbox, скачанные из amoCRM.
 */
class OrmDefaultCreateImboxAttachmentsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        foreach ($this->statements() as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.imbox_attachments CASCADE;
            SQL);
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                CREATE TABLE public.imbox_attachments (
                    id integer NOT NULL,
                    message_id integer NOT NULL,
                    original_url text NOT NULL,
                    url_hash character varying(64) NOT NULL,
                    file_name character varying(255),
                    mime_type character varying(128),
                    size integer,
                    storage_path character varying(512),
                    status character varying(16) NOT NULL DEFAULT 'pending',
                    error text,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.imbox_attachments_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.imbox_attachments_id_seq OWNED BY public.imbox_attachments.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_attachments ALTER COLUMN id SET DEFAULT nextval('public.imbox_attachments_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_attachments
                    ADD CONSTRAINT imbox_attachments_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX imbox_attachments_unique_message_url ON public.imbox_attachments USING btree (message_id, url_hash)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_attachments_index_message ON public.imbox_attachments USING btree (message_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_attachments_index_status ON public.imbox_attachments USING btree (status)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_attachments
                    ADD CONSTRAINT imbox_attachments_fk_message FOREIGN KEY (message_id) REFERENCES public.imbox_messages(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
        ];
    }
}
