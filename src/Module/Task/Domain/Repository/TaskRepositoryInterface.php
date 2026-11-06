<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Repository;

use App\Module\Task\Domain\Entity\Task;

interface TaskRepositoryInterface
{
    public function findById(int $id): ?Task;
    public function findWithDeleted(int $id): ?Task;
    /** @param array<string, mixed> $filters @return list<Task> */
    public function findAll(array $filters = [], bool $includeDeleted = false): array;
    public function maxBoardPosition(string $status): int;
    /** @return list<Task> */
    public function findByStatusForUpdate(string $status): array;
    public function save(Task $task): void;
    public function delete(Task $task): void;
}
