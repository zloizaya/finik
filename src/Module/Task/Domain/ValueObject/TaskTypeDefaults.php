<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\ValueObject;

/**
 * Базовый справочник типов задач.
 *
 * Эти значения используются и миграцией (для backfill задач), и командой
 * `db:seed`. Менять состав/подписи можно только вместе с новой миграцией:
 * уже применённая миграция должна оставаться воспроизводимой.
 */
final class TaskTypeDefaults
{
    /**
     * @return list<array{name: string, color: string, sortOrder: int}>
     */
    public static function definitions(): array
    {
        return [
            ['name' => 'Звонок', 'color' => '#2563EB', 'sortOrder' => 10],
            ['name' => 'Письмо', 'color' => '#16A34A', 'sortOrder' => 20],
            ['name' => 'Встреча', 'color' => '#F59E0B', 'sortOrder' => 30],
            ['name' => 'Другое', 'color' => '#6B7280', 'sortOrder' => 40],
        ];
    }
}
