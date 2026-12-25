<?php

declare(strict_types=1);

namespace App\Module\Task\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddTaskObservers extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE public.tasks ADD COLUMN IF NOT EXISTS manager_id bigint
            SQL,
            <<<'SQL'
                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'tasks_fk_manager'
                    ) THEN
                        ALTER TABLE ONLY public.tasks
                            ADD CONSTRAINT tasks_fk_manager FOREIGN KEY (manager_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL;
                    END IF;
                END
                $$
            SQL,
            <<<'SQL'
                CREATE INDEX IF NOT EXISTS tasks_index_manager_status ON public.tasks USING btree (manager_id, status)
            SQL,
            <<<'SQL'
                CREATE TABLE IF NOT EXISTS public.task_observers (
                    id integer NOT NULL,
                    task_id bigint NOT NULL,
                    user_id bigint NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE IF NOT EXISTS public.task_observers_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.task_observers_id_seq OWNED BY public.task_observers.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_observers ALTER COLUMN id SET DEFAULT nextval('public.task_observers_id_seq'::regclass)
            SQL,
            <<<'SQL'
                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'task_observers_pkey'
                    ) THEN
                        ALTER TABLE ONLY public.task_observers
                            ADD CONSTRAINT task_observers_pkey PRIMARY KEY (id);
                    END IF;
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'task_observers_fk_task'
                    ) THEN
                        ALTER TABLE ONLY public.task_observers
                            ADD CONSTRAINT task_observers_fk_task FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON UPDATE CASCADE ON DELETE CASCADE;
                    END IF;
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'task_observers_fk_user'
                    ) THEN
                        ALTER TABLE ONLY public.task_observers
                            ADD CONSTRAINT task_observers_fk_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE;
                    END IF;
                END
                $$
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX IF NOT EXISTS task_observers_unique_task_user ON public.task_observers USING btree (task_id, user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX IF NOT EXISTS task_observers_index_user_task ON public.task_observers USING btree (user_id, task_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.task_observers CASCADE',
            'DROP SEQUENCE IF EXISTS public.task_observers_id_seq',
            'DROP INDEX IF EXISTS public.tasks_index_manager_status',
            'ALTER TABLE IF EXISTS public.tasks DROP CONSTRAINT IF EXISTS tasks_fk_manager',
            'ALTER TABLE IF EXISTS public.tasks DROP COLUMN IF EXISTS manager_id',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
