<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Service;

use App\Module\Task\Domain\Entity\TaskType;

interface TaskTypeServiceInterface
{
    /**
     * @return list<TaskType>
     */
    public function findAll(bool $onlyActive = false): array;

    public function findById(int $id): TaskType;

    /**
     * @param array{
     *     name: string,
     *     color?: string|null,
     *     sortOrder?: int,
     *     isActive?: bool
     * } $data
     */
    public function create(array $data, ?int $actorId = null): TaskType;

    /**
     * @param array{name?: string, color?: string|null, sortOrder?: int, isActive?: bool} $data
     */
    public function update(int $id, array $data, ?int $actorId = null): TaskType;

    public function delete(int $id, ?int $actorId = null): void;
}
