<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Service;

use App\Module\Task\Domain\Entity\TaskWorkspace;

interface TaskWorkspaceServiceInterface
{
    /**
     * @return list<TaskWorkspace>
     */
    public function findAll(): array;

    public function findById(int $id): TaskWorkspace;

    /**
     * @param array{name: string, description?: string|null, color?: string|null, sortOrder?: int} $data
     */
    public function create(array $data, ?int $actorId = null): TaskWorkspace;

    /**
     * @param array{
     *     name?: string,
     *     description?: string|null,
     *     color?: string|null,
     *     sortOrder?: int,
     *     doneStageId?: int|null,
     *     cancelledStageId?: int|null
     * } $data
     */
    public function update(int $id, array $data, ?int $actorId = null): TaskWorkspace;

    public function delete(int $id, ?int $actorId = null): void;
}
