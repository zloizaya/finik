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

namespace App\Module\Job\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Job: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateJob extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.jobs (
                    id integer NOT NULL,
                    type character varying(255) NOT NULL,
                    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
                    payload text NOT NULL,
                    result text,
                    error text,
                    attempts integer DEFAULT 0 NOT NULL,
                    max_attempts integer DEFAULT 3 NOT NULL,
                    available_at timestamp(0) without time zone NOT NULL,
                    started_at timestamp(0) without time zone,
                    finished_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.jobs_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.jobs
                    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE INDEX jobs_index_status_available ON public.jobs USING btree (status, available_at)
            SQL,
            <<<'SQL'
                CREATE INDEX jobs_index_type ON public.jobs USING btree (type)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.jobs CASCADE;
            SQL);
    }

}
