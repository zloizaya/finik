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

namespace App\Module\Audit\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Audit: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateAudit extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.audit_logs (
                    id integer NOT NULL,
                    entity_type character varying(64) NOT NULL,
                    entity_id character varying(64) NOT NULL,
                    action character varying(16) NOT NULL,
                    user_id character varying(64),
                    changes json NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.audit_logs_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.audit_logs_id_seq OWNED BY public.audit_logs.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.audit_logs ALTER COLUMN id SET DEFAULT nextval('public.audit_logs_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.audit_logs
                    ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE INDEX audit_logs_index_entity ON public.audit_logs USING btree (entity_type, entity_id, created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX audit_logs_index_user ON public.audit_logs USING btree (user_id, created_at)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.audit_logs CASCADE;
            SQL);
    }

}
