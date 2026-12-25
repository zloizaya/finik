<?php

declare(strict_types=1);

namespace App\Module\Task\Migration;

use App\Module\Task\Domain\ValueObject\TaskStageDefaults;
use Cycle\Migrations\Migration;

/**
 * Стадии задач по рабочим пространствам.
 *
 * Создаёт `task_stages`, указатели завершения/отмены на пространстве,
 * привязку `tasks.stage_id` и переносит существующие задачи по старому
 * `tasks.status`. Каждому существующему пространству создаётся базовый
 * набор из пяти стадий.
 */
class OrmDefaultCreateTaskStages extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.task_stages (
                    id integer NOT NULL,
                    workspace_id bigint NOT NULL,
                    name character varying(128) NOT NULL,
                    color character varying(16),
                    sort_order integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.task_stages_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.task_stages_id_seq OWNED BY public.task_stages.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_stages ALTER COLUMN id SET DEFAULT nextval('public.task_stages_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_stages
                    ADD CONSTRAINT task_stages_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_stages
                    ADD CONSTRAINT task_stages_fk_workspace FOREIGN KEY (workspace_id) REFERENCES public.task_workspaces(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX task_stages_unique_workspace_name ON public.task_stages USING btree (workspace_id, lower((name)::text))
            SQL,
            <<<'SQL'
                CREATE INDEX task_stages_index_workspace_sort ON public.task_stages USING btree (workspace_id, sort_order, id)
            SQL,
            'ALTER TABLE public.task_workspaces ADD COLUMN done_stage_id bigint',
            'ALTER TABLE public.task_workspaces ADD COLUMN cancelled_stage_id bigint',
            <<<'SQL'
                ALTER TABLE ONLY public.task_workspaces
                    ADD CONSTRAINT task_workspaces_fk_done_stage FOREIGN KEY (done_stage_id) REFERENCES public.task_stages(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_workspaces
                    ADD CONSTRAINT task_workspaces_fk_cancelled_stage FOREIGN KEY (cancelled_stage_id) REFERENCES public.task_stages(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            'ALTER TABLE public.tasks ADD COLUMN stage_id bigint',
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_stage FOREIGN KEY (stage_id) REFERENCES public.task_stages(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            'CREATE INDEX tasks_index_stage_position ON public.tasks USING btree (stage_id, board_position)',
            'CREATE INDEX tasks_index_workspace_stage_position ON public.tasks USING btree (workspace_id, stage_id, board_position)',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }

        /** @var list<array{id: int|string}> $workspaces */
        $workspaces = $this->database()->query('SELECT id FROM public.task_workspaces ORDER BY id ASC')->fetchAll();
        $defaultWorkspaceId = null;
        foreach ($workspaces as $workspace) {
            $workspaceId = (int) $workspace['id'];
            if ($defaultWorkspaceId === null) {
                $defaultWorkspaceId = $workspaceId;
            }
            $doneStageId = null;
            $cancelledStageId = null;
            foreach (TaskStageDefaults::definitions() as $definition) {
                $this->database()->execute(
                    <<<'SQL'
                        INSERT INTO public.task_stages (workspace_id, name, color, sort_order, created_at)
                        VALUES (:workspaceId, :name, :color, :sortOrder, CURRENT_TIMESTAMP)
                    SQL,
                    [
                        'workspaceId' => $workspaceId,
                        'name' => $definition['name'],
                        'color' => $definition['color'],
                        'sortOrder' => $definition['sortOrder'],
                    ],
                );
                $nameLow = mb_strtolower($definition['name']);
                if ($nameLow === mb_strtolower(TaskStageDefaults::DONE_NAME)) {
                    /** @var list<array{id: int|string}> $rows */
                    $rows = $this->database()->query(
                        'SELECT id FROM public.task_stages WHERE workspace_id = :workspaceId AND lower(name) = lower(:name) LIMIT 1',
                        ['workspaceId' => $workspaceId, 'name' => $definition['name']],
                    )->fetchAll();
                    $doneStageId = isset($rows[0]['id']) ? (int) $rows[0]['id'] : null;
                }
                if ($nameLow === mb_strtolower(TaskStageDefaults::CANCELLED_NAME)) {
                    /** @var list<array{id: int|string}> $rows */
                    $rows = $this->database()->query(
                        'SELECT id FROM public.task_stages WHERE workspace_id = :workspaceId AND lower(name) = lower(:name) LIMIT 1',
                        ['workspaceId' => $workspaceId, 'name' => $definition['name']],
                    )->fetchAll();
                    $cancelledStageId = isset($rows[0]['id']) ? (int) $rows[0]['id'] : null;
                }
            }
            $this->database()->execute(
                'UPDATE public.task_workspaces SET done_stage_id = :done, cancelled_stage_id = :cancelled WHERE id = :id',
                ['done' => $doneStageId, 'cancelled' => $cancelledStageId, 'id' => $workspaceId],
            );
        }

        $legacyStatuses = [
            'todo' => TaskStageDefaults::TODO_NAME,
            'in_progress' => TaskStageDefaults::IN_PROGRESS_NAME,
            'review' => TaskStageDefaults::REVIEW_NAME,
            'done' => TaskStageDefaults::DONE_NAME,
            'cancelled' => TaskStageDefaults::CANCELLED_NAME,
        ];
        $fallbackWorkspaceId = $defaultWorkspaceId ?? 0;
        foreach ($legacyStatuses as $status => $stageName) {
            $this->database()->execute(
                <<<'SQL'
                    UPDATE public.tasks AS t
                    SET stage_id = s.id
                    FROM public.task_stages AS s
                    WHERE s.workspace_id = COALESCE(t.workspace_id, :defaultWorkspaceId)
                      AND lower(s.name) = lower(:stageName)
                      AND t.status = :status
                      AND t.stage_id IS NULL
                SQL,
                [
                    'defaultWorkspaceId' => $fallbackWorkspaceId,
                    'stageName' => $stageName,
                    'status' => $status,
                ],
            );
        }
        $this->database()->execute(
            <<<'SQL'
                UPDATE public.tasks AS t
                SET stage_id = (
                    SELECT s.id
                    FROM public.task_stages AS s
                    WHERE s.workspace_id = COALESCE(t.workspace_id, :defaultWorkspaceId)
                    ORDER BY s.sort_order ASC, s.id ASC
                    LIMIT 1
                )
                WHERE t.stage_id IS NULL
            SQL,
            ['defaultWorkspaceId' => $fallbackWorkspaceId],
        );
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE public.tasks DROP CONSTRAINT IF EXISTS tasks_fk_stage',
            'DROP INDEX IF EXISTS public.tasks_index_workspace_stage_position',
            'DROP INDEX IF EXISTS public.tasks_index_stage_position',
            'ALTER TABLE public.tasks DROP COLUMN IF EXISTS stage_id',
            'ALTER TABLE public.task_workspaces DROP CONSTRAINT IF EXISTS task_workspaces_fk_done_stage',
            'ALTER TABLE public.task_workspaces DROP CONSTRAINT IF EXISTS task_workspaces_fk_cancelled_stage',
            'ALTER TABLE public.task_workspaces DROP COLUMN IF EXISTS done_stage_id',
            'ALTER TABLE public.task_workspaces DROP COLUMN IF EXISTS cancelled_stage_id',
            'DROP TABLE IF EXISTS public.task_stages CASCADE',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
