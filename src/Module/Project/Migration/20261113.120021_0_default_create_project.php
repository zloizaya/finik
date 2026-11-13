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

namespace App\Module\Project\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Project: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateProject extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.project_members (
                    id integer NOT NULL,
                    project_id bigint NOT NULL,
                    user_id bigint NOT NULL,
                    role character varying(16) DEFAULT 'member'::character varying NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.projects (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    code character varying(64),
                    status character varying(20) DEFAULT 'active'::character varying NOT NULL,
                    starts_at date,
                    ends_at date,
                    budget_amount bigint,
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    customer_id bigint,
                    responsible_user_id bigint,
                    description text,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.project_members_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.projects_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.project_members_id_seq OWNED BY public.project_members.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.projects_id_seq OWNED BY public.projects.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.project_members ALTER COLUMN id SET DEFAULT nextval('public.project_members_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.projects ALTER COLUMN id SET DEFAULT nextval('public.projects_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.project_members
                    ADD CONSTRAINT project_members_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.projects
                    ADD CONSTRAINT projects_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.project_members
                    ADD CONSTRAINT project_members_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.project_members
                    ADD CONSTRAINT project_members_foreign_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.projects
                    ADD CONSTRAINT projects_foreign_customer_id FOREIGN KEY (customer_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.projects
                    ADD CONSTRAINT projects_foreign_responsible_user_id FOREIGN KEY (responsible_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX project_members_index_project_id_6aca62ef58fea ON public.project_members USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX project_members_index_user_id_6aca62ef6466c ON public.project_members USING btree (user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX projects_index_customer_id_6aca62eec3e7e ON public.projects USING btree (customer_id)
            SQL,
            <<<'SQL'
                CREATE INDEX projects_index_responsible_user_id_6aca62eece10d ON public.projects USING btree (responsible_user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX projects_index_status ON public.projects USING btree (status)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_project_members_project_user ON public.project_members USING btree (project_id, user_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_projects_code ON public.projects USING btree (code)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_projects_name ON public.projects USING btree (name)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.projects, public.project_members CASCADE;
            SQL);
    }

}
