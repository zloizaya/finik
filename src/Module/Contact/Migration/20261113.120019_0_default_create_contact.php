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

namespace App\Module\Contact\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Contact: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateContact extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.contact_comments (
                    id integer NOT NULL,
                    contact_id bigint NOT NULL,
                    content text NOT NULL,
                    author_id bigint,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.contacts (
                    id integer NOT NULL,
                    full_name character varying(255) NOT NULL,
                    "position" character varying(255),
                    phone character varying(20),
                    email character varying(255),
                    counterparty_id bigint,
                    responsible_id bigint,
                    status character varying(16) DEFAULT 'active'::character varying NOT NULL,
                    tags jsonb,
                    notes text,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    is_available_for_all boolean DEFAULT true NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.contact_comments_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.contacts_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.contact_comments_id_seq OWNED BY public.contact_comments.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.contacts_id_seq OWNED BY public.contacts.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contact_comments ALTER COLUMN id SET DEFAULT nextval('public.contact_comments_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contacts ALTER COLUMN id SET DEFAULT nextval('public.contacts_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contact_comments
                    ADD CONSTRAINT contact_comments_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contacts
                    ADD CONSTRAINT contacts_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contact_comments
                    ADD CONSTRAINT contact_comments_fk_author FOREIGN KEY (author_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contact_comments
                    ADD CONSTRAINT contact_comments_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contacts
                    ADD CONSTRAINT contacts_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contacts
                    ADD CONSTRAINT contacts_fk_responsible FOREIGN KEY (responsible_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX contact_comments_index_contact_created ON public.contact_comments USING btree (contact_id, created_at, id)
            SQL,
            <<<'SQL'
                CREATE INDEX contacts_index_counterparty_id ON public.contacts USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX contacts_index_email_unique ON public.contacts USING btree (lower((email)::text)) WHERE ((deleted_at IS NULL) AND (email IS NOT NULL))
            SQL,
            <<<'SQL'
                CREATE INDEX contacts_index_full_name ON public.contacts USING btree (full_name)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX contacts_index_phone_unique ON public.contacts USING btree (phone) WHERE ((deleted_at IS NULL) AND (phone IS NOT NULL))
            SQL,
            <<<'SQL'
                CREATE INDEX contacts_index_responsible_id_6af5b0cbbac71 ON public.contacts USING btree (responsible_id)
            SQL,
            <<<'SQL'
                CREATE INDEX contacts_index_status ON public.contacts USING btree (status)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.contacts, public.contact_comments CASCADE;
            SQL);
    }

}
