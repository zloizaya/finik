<?php

declare(strict_types=1);

namespace App\Module\Task\Migration;

use App\Module\Task\Domain\ValueObject\TaskWorkspaceDefaults;
use Cycle\Migrations\Migration;

/**
 * Рабочие пространства задач и linkage `tasks.workspace_id`.
 *
 * Создаёт дефолтное пространство и переносит в него все существующие задачи,
 * чтобы `workspace_id` можно было сделать NOT NULL.
 */
class OrmDefaultCreateTaskWorkspaces extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.task_workspaces (
                    id integer NOT NULL,
                    name character varying(128) NOT NULL,
                    description character varying(500),
                    color character varying(16),
                    sort_order integer DEFAULT 0 NOT NULL,
                    is_default boolean DEFAULT false NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.task_workspaces_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.task_workspaces_id_seq OWNED BY public.task_workspaces.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_workspaces ALTER COLUMN id SET DEFAULT nextval('public.task_workspaces_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_workspaces
                    ADD CONSTRAINT task_workspaces_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX task_workspaces_unique_name ON public.task_workspaces USING btree (lower((name)::text))
            SQL,
            <<<'SQL'
                CREATE INDEX task_workspaces_index_sort ON public.task_workspaces USING btree (sort_order, id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX task_workspaces_unique_default ON public.task_workspaces USING btree (is_default) WHERE is_default
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }

        $default = TaskWorkspaceDefaults::defaultWorkspace();
        $this->database()->execute(
            <<<'SQL'
                INSERT INTO public.task_workspaces (name, description, color, sort_order, is_default, created_at)
                VALUES (:name, :description, :color, :sortOrder, true, CURRENT_TIMESTAMP)
            SQL,
            [
                'name' => $default['name'],
                'description' => $default['description'],
                'color' => $default['color'],
                'sortOrder' => $default['sortOrder'],
            ],
        );

        $statements = [
            'ALTER TABLE public.tasks ADD COLUMN workspace_id bigint',
            <<<'SQL'
                UPDATE public.tasks
                SET workspace_id = (
                    SELECT id FROM public.task_workspaces WHERE is_default = true ORDER BY id LIMIT 1
                )
                WHERE workspace_id IS NULL
            SQL,
            // Soft-deleted задачи не должны навсегда блокировать удаление
            // пространства: FK обнуляет их ссылку (активные задачи защищены
            // проверкой countByWorkspace в сервисе).
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_workspace FOREIGN KEY (workspace_id) REFERENCES public.task_workspaces(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            'CREATE INDEX tasks_index_workspace_status_position ON public.tasks USING btree (workspace_id, status, board_position)',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE public.tasks DROP CONSTRAINT IF EXISTS tasks_fk_workspace',
            'DROP INDEX IF EXISTS public.tasks_index_workspace_status_position',
            'ALTER TABLE public.tasks DROP COLUMN IF EXISTS workspace_id',
            'DROP TABLE IF EXISTS public.task_workspaces CASCADE',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
