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

namespace App\Module\Bot\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Bot: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateBot extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.bot_link_codes (
                    id integer NOT NULL,
                    code character varying(255) NOT NULL,
                    user_id bigint NOT NULL,
                    expires_at timestamp(0) without time zone NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.bot_processed_updates (
                    id integer NOT NULL,
                    provider character varying(255) NOT NULL,
                    update_id character varying(255) NOT NULL,
                    processed_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.bot_user_links (
                    id integer NOT NULL,
                    provider character varying(255) NOT NULL,
                    external_user_id character varying(255) NOT NULL,
                    user_id bigint NOT NULL,
                    display_name character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bot_link_codes_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bot_processed_updates_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bot_user_links_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bot_link_codes_id_seq OWNED BY public.bot_link_codes.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bot_processed_updates_id_seq OWNED BY public.bot_processed_updates.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bot_user_links_id_seq OWNED BY public.bot_user_links.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bot_link_codes ALTER COLUMN id SET DEFAULT nextval('public.bot_link_codes_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bot_processed_updates ALTER COLUMN id SET DEFAULT nextval('public.bot_processed_updates_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bot_user_links ALTER COLUMN id SET DEFAULT nextval('public.bot_user_links_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bot_link_codes
                    ADD CONSTRAINT bot_link_codes_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bot_processed_updates
                    ADD CONSTRAINT bot_processed_updates_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bot_user_links
                    ADD CONSTRAINT bot_user_links_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bot_link_codes
                    ADD CONSTRAINT bot_link_codes_foreign_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bot_user_links
                    ADD CONSTRAINT bot_user_links_foreign_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX bot_link_codes_index_expires_at ON public.bot_link_codes USING btree (expires_at)
            SQL,
            <<<'SQL'
                CREATE INDEX bot_link_codes_index_user_id_6ace11762d3c7 ON public.bot_link_codes USING btree (user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bot_processed_updates_index_processed_at ON public.bot_processed_updates USING btree (processed_at)
            SQL,
            <<<'SQL'
                CREATE INDEX bot_user_links_index_user_id_6ace11752a5db ON public.bot_user_links USING btree (user_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_bot_link_codes_code ON public.bot_link_codes USING btree (code)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_bot_processed_updates_provider_update ON public.bot_processed_updates USING btree (provider, update_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_bot_user_links_provider_external ON public.bot_user_links USING btree (provider, external_user_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.bot_user_links, public.bot_processed_updates, public.bot_link_codes CASCADE;
            SQL);
    }

}
