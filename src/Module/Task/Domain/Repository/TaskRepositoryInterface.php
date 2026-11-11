<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Repository;

use App\Module\Task\Domain\Entity\Task;

interface TaskRepositoryInterface
{
    public function findById(int $id): ?Task;
    public function findWithDeleted(int $id): ?Task;
    /**
     * Задачи, привязанные к сущности CRM (`deal` и т.п.), в порядке `id ASC`.
     *
     * @return list<Task>
     */
    public function findByEntity(string $entityType, int $entityId): array;

    /**
     * Количество открытых задач по сущностям CRM одним запросом (без N+1).
     *
     * @param list<int> $entityIds
     *
     * @return array<int, int> ключ — id сущности
     */
    public function countOpenByEntity(string $entityType, array $entityIds): array;
    /** @param array<string, mixed> $filters @return list<Task> */
    public function findAll(array $filters = [], bool $includeDeleted = false): array;
    public function maxBoardPosition(string $status): int;
    /** @return list<Task> */
    public function findByStatusForUpdate(string $status): array;
    public function save(Task $task): void;
    public function delete(Task $task): void;
}
