<?php

declare(strict_types=1);

namespace App\Module\Task\Migration;

use App\Module\Task\Domain\ValueObject\TaskTypeDefaults;
use Cycle\Migrations\Migration;

/**
 * Справочник типов задач и linkage `tasks.type_id`.
 *
 * Миграция сразу создаёт базовые типы (Звонок/Письмо/Встреча/Другое),
 * чтобы можно было выполнить backfill уже существующих задач. `db:seed`
 * затем идемпотентно досоздаёт недостающие базовые типы.
 */
class OrmDefaultCreateTaskTypes extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.task_types (
                    id integer NOT NULL,
                    name character varying(128) NOT NULL,
                    color character varying(16),
                    sort_order integer DEFAULT 0 NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.task_types_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.task_types_id_seq OWNED BY public.task_types.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_types ALTER COLUMN id SET DEFAULT nextval('public.task_types_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.task_types
                    ADD CONSTRAINT task_types_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX task_types_unique_name ON public.task_types USING btree (lower((name)::text))
            SQL,
            <<<'SQL'
                CREATE INDEX task_types_index_active_sort ON public.task_types USING btree (is_active, sort_order, id)
            SQL,
            <<<'SQL'
                ALTER TABLE public.tasks ADD COLUMN type_id bigint
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tasks
                    ADD CONSTRAINT tasks_fk_type FOREIGN KEY (type_id) REFERENCES public.task_types(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX tasks_index_type_id ON public.tasks USING btree (type_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }

        foreach (TaskTypeDefaults::definitions() as $definition) {
            $this->database()->execute(
                <<<'SQL'
                    INSERT INTO public.task_types (name, color, sort_order, is_active, created_at)
                    SELECT :name, :color, :sortOrder, true, CURRENT_TIMESTAMP
                    WHERE NOT EXISTS (
                        SELECT 1 FROM public.task_types WHERE lower((name)::text) = lower(:checkName)
                    )
                SQL,
                [
                    'name' => $definition['name'],
                    'color' => $definition['color'],
                    'sortOrder' => $definition['sortOrder'],
                    'checkName' => $definition['name'],
                ],
            );
        }

        // Старый фронтенд писал тип в описание: "Тип: Звонок · Время: 10:00".
        // Переносим метку в type_id, само описание не меняем.
        $this->database()->execute(<<<'SQL'
            UPDATE public.tasks AS t
            SET type_id = tt.id
            FROM public.task_types AS tt
            WHERE t.type_id IS NULL
              AND t.description IS NOT NULL
              AND lower(tt.name) = lower(
                  substring(t.description from 'Тип:[[:space:]]*([^[:space:]·]+)')
              )
            SQL);
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE public.tasks DROP CONSTRAINT IF EXISTS tasks_fk_type',
            'DROP INDEX IF EXISTS public.tasks_index_type_id',
            'ALTER TABLE public.tasks DROP COLUMN IF EXISTS type_id',
            'DROP TABLE IF EXISTS public.task_types CASCADE',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
