<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Repository;

use App\Module\Task\Domain\Entity\TaskStage;

interface TaskStageRepositoryInterface
{
    public function findById(int $id): ?TaskStage;

    /**
     * @return list<TaskStage>
     */
    public function findAll(): array;

    /**
     * @return list<TaskStage>
     */
    public function findByWorkspace(int $workspaceId): array;

    public function existsByName(int $workspaceId, string $name, ?int $exceptId = null): bool;

    public function countByWorkspace(int $workspaceId): int;

    public function maxSortOrder(int $workspaceId): int;

    public function save(TaskStage $stage): void;

    public function delete(TaskStage $stage): void;
}
