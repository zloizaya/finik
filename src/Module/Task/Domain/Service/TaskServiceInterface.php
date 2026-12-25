<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Service;

use App\Module\Task\Domain\Entity\Task;

interface TaskServiceInterface
{
    public function create(array $data, ?int $actorId = null): Task;
    public function update(int $id, array $data, ?int $actorId = null): Task;
    public function delete(int $id, ?int $actorId = null): void;
    public function restore(int $id, ?int $actorId = null): Task;
    public function move(int $id, int|string $stage, ?int $boardPosition = null, ?int $actorId = null): Task;
    public function bulkStatus(array $ids, int|string $stage, ?int $actorId = null): array;
    /** @param array<string, mixed>|int|null $assignee */
    public function assign(int $id, array|int|null $assignee, ?int $actorId = null): Task;
    public function complete(int $id, ?int $actorId = null): Task;
    public function reopen(int $id, ?int $actorId = null): Task;
    public function findById(int $id): Task;
}
