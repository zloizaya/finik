<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Repository;

use App\Module\Task\Domain\Entity\TaskType;

interface TaskTypeRepositoryInterface
{
    public function findById(int $id): ?TaskType;

    /**
     * @return list<TaskType>
     */
    public function findAll(bool $onlyActive = false): array;

    public function findByName(string $name): ?TaskType;

    public function existsByName(string $name, ?int $exceptId = null): bool;

    public function maxSortOrder(): int;

    public function save(TaskType $type): void;

    public function delete(TaskType $type): void;
}
