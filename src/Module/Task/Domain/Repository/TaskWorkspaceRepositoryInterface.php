<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Repository;

use App\Module\Task\Domain\Entity\TaskWorkspace;

interface TaskWorkspaceRepositoryInterface
{
    public function findById(int $id): ?TaskWorkspace;

    /**
     * @return list<TaskWorkspace>
     */
    public function findAll(): array;

    public function findDefault(): ?TaskWorkspace;

    public function findByName(string $name): ?TaskWorkspace;

    public function existsByName(string $name, ?int $exceptId = null): bool;

    public function maxSortOrder(): int;

    public function save(TaskWorkspace $workspace): void;

    public function delete(TaskWorkspace $workspace): void;
}
