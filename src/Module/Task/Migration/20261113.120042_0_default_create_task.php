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

namespace App\Module\Task\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Task: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateTask extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.tasks (
                    id integer NOT NULL,
                    title character varying(255) NOT NULL,
                    description text,
                    status character varying(16) DEFAULT 'todo'::character varying NOT NULL,
                    priority character varying(16) DEFAULT 'normal'::character varying NOT NULL,
                    due_date date,
                    completed_at timestamp(0) without time zone,
                    assignee_id bigint,
                    author_id bigint,
                    project_id bigint,
                    counterparty_id bigint,
                    document_id bigint,
                    legal_entity_id bigint,
                    board_position integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    entity_type character varying(32),
                    entity_id bigint
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.tasks_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.tasks_id_seq OWNED BY public.tasks.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks ALTER COLUMN id SET DEFAULT nextval('public.tasks_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_assignee FOREIGN KEY (assignee_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_author FOREIGN KEY (author_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_document FOREIGN KEY (document_id) REFERENCES public.documents(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_project FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_assignee_id_6aedeabfed57b ON public.tasks USING btree (assignee_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_assignee_status ON public.tasks USING btree (assignee_id, status)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_author_id_6aedeabfed5a0 ON public.tasks USING btree (author_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_counterparty_id ON public.tasks USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_document_id ON public.tasks USING btree (document_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_entity ON public.tasks USING btree (entity_type, entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_legal_entity_id_6aedeac028065 ON public.tasks USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_project_id ON public.tasks USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_status_due ON public.tasks USING btree (status, due_date)
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_status_position ON public.tasks USING btree (status, board_position)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.tasks CASCADE;
            SQL);
    }

}
