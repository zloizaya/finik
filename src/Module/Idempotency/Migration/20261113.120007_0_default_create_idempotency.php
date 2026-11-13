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

namespace App\Module\Idempotency\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Idempotency: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateIdempotency extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.idempotency_keys (
                    id integer NOT NULL,
                    idempotency_key character varying(255) NOT NULL,
                    endpoint character varying(255) NOT NULL,
                    request_hash character varying(255) NOT NULL,
                    response_status integer,
                    response_body text,
                    response_content_type character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    expires_at timestamp(0) without time zone NOT NULL,
                    user_id character varying(255) DEFAULT ''::character varying NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.idempotency_keys_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.idempotency_keys_id_seq OWNED BY public.idempotency_keys.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.idempotency_keys ALTER COLUMN id SET DEFAULT nextval('public.idempotency_keys_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.idempotency_keys
                    ADD CONSTRAINT idempotency_keys_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE INDEX idempotency_keys_index_expires_at ON public.idempotency_keys USING btree (expires_at)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX idempotency_keys_index_key_user ON public.idempotency_keys USING btree (idempotency_key, user_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.idempotency_keys CASCADE;
            SQL);
    }

}
