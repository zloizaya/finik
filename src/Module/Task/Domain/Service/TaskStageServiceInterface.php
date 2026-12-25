<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Service;

use App\Module\Task\Domain\Entity\TaskStage;

interface TaskStageServiceInterface
{
    /**
     * @return list<TaskStage>
     */
    public function findAllByWorkspace(int $workspaceId): array;

    public function findById(int $id): TaskStage;

    /**
     * @param array{workspaceId: int, name: string, color?: string|null, sortOrder?: int} $data
     */
    public function create(array $data, ?int $actorId = null): TaskStage;

    /**
     * @param array{name?: string, color?: string|null, sortOrder?: int} $data
     */
    public function update(int $id, array $data, ?int $actorId = null): TaskStage;

    public function delete(int $id, ?int $actorId = null): void;

    /**
     * @param list<int> $stageIds
     *
     * @return list<TaskStage>
     */
    public function reorder(int $workspaceId, array $stageIds, ?int $actorId = null): array;
}
