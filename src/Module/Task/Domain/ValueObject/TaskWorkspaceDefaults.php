<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\ValueObject;

/**
 * Дефолтное рабочее пространство задач, которое создаётся миграцией и
 * идемпотентно досоздаётся `db:seed`.
 */
final class TaskWorkspaceDefaults
{
    public const DEFAULT_NAME = 'Общие задачи';

    /**
     * @return array{name: string, description: string|null, color: string|null, sortOrder: int}
     */
    public static function defaultWorkspace(): array
    {
        return [
            'name' => self::DEFAULT_NAME,
            'description' => 'Пространство по умолчанию для задач',
            'color' => '#2563EB',
            'sortOrder' => 0,
        ];
    }
}
