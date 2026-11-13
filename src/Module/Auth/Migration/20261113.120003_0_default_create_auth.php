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

namespace App\Module\Auth\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Auth: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateAuth extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.api_tokens (
                    id integer NOT NULL,
                    user_id integer NOT NULL,
                    expires_at timestamp(0) without time zone,
                    token_hash character varying(64) NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.login_attempts (
                    id integer NOT NULL,
                    email_hash character varying(64) NOT NULL,
                    ip character varying(45) NOT NULL,
                    attempted_at timestamp(0) without time zone NOT NULL,
                    success boolean DEFAULT false NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.users (
                    id integer NOT NULL,
                    email character varying(255) NOT NULL,
                    password_hash character varying(255) NOT NULL,
                    first_name character varying(100),
                    last_name character varying(100),
                    middle_name character varying(100),
                    phone character varying(32)
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.api_tokens_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.login_attempts_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.users_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.api_tokens_id_seq OWNED BY public.api_tokens.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.login_attempts_id_seq OWNED BY public.login_attempts.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.api_tokens ALTER COLUMN id SET DEFAULT nextval('public.api_tokens_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.login_attempts ALTER COLUMN id SET DEFAULT nextval('public.login_attempts_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.api_tokens
                    ADD CONSTRAINT api_tokens_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.login_attempts
                    ADD CONSTRAINT login_attempts_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.users
                    ADD CONSTRAINT users_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.api_tokens
                    ADD CONSTRAINT api_tokens_foreign_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX api_tokens_index_token_hash ON public.api_tokens USING btree (token_hash)
            SQL,
            <<<'SQL'
                CREATE INDEX api_tokens_index_user_id ON public.api_tokens USING btree (user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX login_attempts_index_pair_time ON public.login_attempts USING btree (email_hash, ip, attempted_at)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX users_index_email ON public.users USING btree (email)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.users, public.login_attempts, public.api_tokens CASCADE;
            SQL);
    }

}
