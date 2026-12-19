<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Repository;

use App\Module\Task\Domain\Entity\Task;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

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

    /** Количество задач, привязанных к типу (для защиты используемого типа от удаления). */
    public function countByType(int $typeId): int;

    /** Количество неудалённых задач в рабочем пространстве. */
    public function countByWorkspace(int $workspaceId): int;

    /** Количество неудалённых задач на стадии. */
    public function countByStage(int $stageId): int;

    /** @return list<Task> */
    public function findByWorkspace(int $workspaceId): array;

    /**
     * Постраничная выборка с серверной фильтрацией и сортировкой.
     *
     * Сортировка выполняется после выборки, чтобы семантический порядок
     * приоритетов (`urgent` → `low`) не зависел от алфавитного порядка строк.
     *
     * @param array<string, mixed> $filters
     *
     * @return PaginatedResult<Task>
     */
    public function findPage(
        array $filters,
        PaginationParams $params,
        string $sort = 'dueDate',
        string $direction = 'asc',
        bool $includeDeleted = false,
    ): PaginatedResult;
    public function maxBoardPosition(int $stageId): int;
    /** @return list<Task> */
    public function findByStageForUpdate(int $stageId): array;
    public function save(Task $task): void;
    public function delete(Task $task): void;
}
