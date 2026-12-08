<?php

declare(strict_types=1);

namespace App\Module\Absence\Migration;

use Cycle\Migrations\Migration;
use RuntimeException;

use function array_map;
use function count;
use function implode;
use function is_array;
use function sprintf;

/**
 * Переводит отсутствия с системных пользователей на карточки сотрудников.
 *
 * Absence создавался с `absences.user_id → users.id`, хотя календарь должен
 * показывать сотрудников (`employees`) — в том числе тех, у кого нет учётной
 * записи. Миграция добавляет `employee_id`, бэкфиллит его через
 * `employees.user_id` и только после успешной проверки делает обязательным.
 *
 * Если хотя бы одна запись не находит сотрудника, миграция останавливается до
 * любых изменений схемы: удалять такие отсутствия молча нельзя, нужно выбрать
 * безопасную стратегию (создать/привязать сотрудника или перепривязать запись).
 * `down()` симметрично восстанавливает `user_id`; записи, чей сотрудник не
 * привязан к пользователю, также останавливают откат.
 */
class OrmDefaultMoveAbsencesToEmployees extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $unmatched = $this->rows(
            <<<'SQL'
                SELECT a.id, a.user_id
                FROM public.absences a
                LEFT JOIN public.employees e ON e.user_id = a.user_id
                WHERE e.id IS NULL
                ORDER BY a.id
            SQL,
        );

        if ($unmatched !== []) {
            throw new RuntimeException(self::unmatchedMessage('сотрудником', $unmatched, 'user_id'));
        }

        $statements = [
            <<<'SQL'
                ALTER TABLE public.absences ADD COLUMN employee_id integer
            SQL,
            <<<'SQL'
                UPDATE public.absences a
                SET employee_id = e.id
                FROM public.employees e
                WHERE e.user_id = a.user_id
            SQL,
            <<<'SQL'
                ALTER TABLE public.absences ALTER COLUMN employee_id SET NOT NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absences
                    ADD CONSTRAINT absences_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX absences_index_employee_period ON public.absences USING btree (employee_id, start_date, end_date)
            SQL,
            <<<'SQL'
                ALTER TABLE public.absences DROP CONSTRAINT IF EXISTS absences_fk_user
            SQL,
            <<<'SQL'
                DROP INDEX IF EXISTS public.absences_index_user_period
            SQL,
            <<<'SQL'
                ALTER TABLE public.absences DROP COLUMN IF EXISTS user_id
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $unmatched = $this->rows(
            <<<'SQL'
                SELECT a.id, a.employee_id
                FROM public.absences a
                LEFT JOIN public.employees e ON e.id = a.employee_id
                WHERE e.user_id IS NULL
                ORDER BY a.id
            SQL,
        );

        if ($unmatched !== []) {
            throw new RuntimeException(self::unmatchedMessage('системным пользователем', $unmatched, 'employee_id'));
        }

        $statements = [
            <<<'SQL'
                ALTER TABLE public.absences ADD COLUMN user_id integer
            SQL,
            <<<'SQL'
                UPDATE public.absences a
                SET user_id = e.user_id
                FROM public.employees e
                WHERE e.id = a.employee_id
            SQL,
            <<<'SQL'
                ALTER TABLE public.absences ALTER COLUMN user_id SET NOT NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absences
                    ADD CONSTRAINT absences_fk_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX absences_index_user_period ON public.absences USING btree (user_id, start_date, end_date)
            SQL,
            <<<'SQL'
                ALTER TABLE public.absences DROP CONSTRAINT IF EXISTS absences_fk_employee
            SQL,
            <<<'SQL'
                DROP INDEX IF EXISTS public.absences_index_employee_period
            SQL,
            <<<'SQL'
                ALTER TABLE public.absences DROP COLUMN IF EXISTS employee_id
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    /**
     * @param non-empty-string $sql
     * @return list<array<array-key, mixed>>
     */
    private function rows(string $sql): array
    {
        $result = [];
        foreach ($this->database()->query($sql) as $row) {
            if (is_array($row)) {
                $result[] = $row;
            }
        }

        return $result;
    }

    /**
     * @param list<array<array-key, mixed>> $rows
     */
    private static function unmatchedMessage(string $target, array $rows, string $sourceColumn): string
    {
        $ids = array_map(static fn(array $row): string => (string) $row['id'], $rows);
        $sources = array_map(static fn(array $row): string => (string) $row[$sourceColumn], $rows);

        return sprintf(
            'Нельзя перевести отсутствия: %d записей не удалось сопоставить с %s (ids: %s; %s: %s). Изменения схемы не применены.',
            count($rows),
            $target,
            implode(', ', $ids),
            $sourceColumn,
            implode(', ', $sources),
        );
    }
}
