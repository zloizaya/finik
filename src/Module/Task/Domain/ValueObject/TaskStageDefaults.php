<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\ValueObject;

/**
 * Базовые стадии задач для каждого рабочего пространства.
 *
 * Используются миграцией, сервисом пространств и `db:seed`, чтобы новый
 * workspace сразу получал привычный набор колонок канбана.
 */
final class TaskStageDefaults
{
    public const TODO_NAME = 'К выполнению';
    public const IN_PROGRESS_NAME = 'В работе';
    public const REVIEW_NAME = 'На проверке';
    public const DONE_NAME = 'Готово';
    public const CANCELLED_NAME = 'Отменено';

    /**
     * @return list<array{name: string, color: string, sortOrder: int}>
     */
    public static function definitions(): array
    {
        return [
            ['name' => self::TODO_NAME, 'color' => '#6B7280', 'sortOrder' => 10],
            ['name' => self::IN_PROGRESS_NAME, 'color' => '#2563EB', 'sortOrder' => 20],
            ['name' => self::REVIEW_NAME, 'color' => '#F59E0B', 'sortOrder' => 30],
            ['name' => self::DONE_NAME, 'color' => '#16A34A', 'sortOrder' => 40],
            ['name' => self::CANCELLED_NAME, 'color' => '#DC2626', 'sortOrder' => 50],
        ];
    }

    /**
     * Название базовой стадии для legacy-статуса задачи.
     */
    public static function nameForLegacyStatus(string $status): string
    {
        return match ($status) {
            'in_progress' => self::IN_PROGRESS_NAME,
            'review' => self::REVIEW_NAME,
            'done' => self::DONE_NAME,
            'cancelled' => self::CANCELLED_NAME,
            default => self::TODO_NAME,
        };
    }
}
