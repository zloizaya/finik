<?php

declare(strict_types=1);

namespace App\Module\Task\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddTaskAssignees extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.task_assignees (
                    id integer NOT NULL,
                    task_id bigint NOT NULL,
                    user_id bigint NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.task_assignees_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.task_assignees_id_seq OWNED BY public.task_assignees.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_assignees ALTER COLUMN id SET DEFAULT nextval('public.task_assignees_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_assignees
                    ADD CONSTRAINT task_assignees_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_assignees
                    ADD CONSTRAINT task_assignees_fk_task FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_assignees
                    ADD CONSTRAINT task_assignees_fk_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX task_assignees_unique_task_user ON public.task_assignees USING btree (task_id, user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX task_assignees_index_user_task ON public.task_assignees USING btree (user_id, task_id)
            SQL,
            <<<'SQL'
                INSERT INTO public.task_assignees (task_id, user_id, sort_order)
                SELECT id, assignee_id, 0
                FROM public.tasks
                WHERE assignee_id IS NOT NULL
                ON CONFLICT (task_id, user_id) DO NOTHING
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.task_assignees CASCADE',
            'DROP SEQUENCE IF EXISTS public.task_assignees_id_seq',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
