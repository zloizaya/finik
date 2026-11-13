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

namespace App\Module\Department\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Department: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateDepartment extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.departments (
                    id integer NOT NULL,
                    name character varying(150) NOT NULL,
                    code character varying(32),
                    legal_entity_id bigint,
                    parent_id bigint,
                    responsible_user_id bigint,
                    is_active boolean DEFAULT true NOT NULL,
                    description text,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    CONSTRAINT departments_check_parent CHECK ((parent_id <> id))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.departments_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.departments_id_seq OWNED BY public.departments.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.departments ALTER COLUMN id SET DEFAULT nextval('public.departments_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.departments
                    ADD CONSTRAINT departments_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.departments
                    ADD CONSTRAINT departments_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.departments
                    ADD CONSTRAINT departments_fk_parent FOREIGN KEY (parent_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.departments
                    ADD CONSTRAINT departments_fk_responsible_user FOREIGN KEY (responsible_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX departments_index_is_active ON public.departments USING btree (is_active)
            SQL,
            <<<'SQL'
                CREATE INDEX departments_index_legal_entity_id ON public.departments USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX departments_index_parent_id ON public.departments USING btree (parent_id)
            SQL,
            <<<'SQL'
                CREATE INDEX departments_index_responsible_user_id ON public.departments USING btree (responsible_user_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX departments_unique_code_scope ON public.departments USING btree (lower((code)::text), COALESCE(legal_entity_id, (0)::bigint)) WHERE (code IS NOT NULL)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX departments_unique_name_scope ON public.departments USING btree (lower((name)::text), COALESCE(legal_entity_id, (0)::bigint))
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.departments CASCADE;
            SQL);
    }

}
