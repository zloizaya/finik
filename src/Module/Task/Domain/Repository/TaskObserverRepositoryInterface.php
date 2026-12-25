<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Repository;

use App\Module\Task\Domain\Entity\TaskObserver;

interface TaskObserverRepositoryInterface
{
    /** @return list<TaskObserver> */
    public function findByTaskId(int $taskId): array;

    /**
     * @param list<int> $taskIds
     *
     * @return array<int, list<TaskObserver>>
     */
    public function findByTaskIds(array $taskIds): array;

    /** @return list<int> */
    public function findTaskIdsByUserId(int $userId): array;

    /**
     * @param list<int> $userIds
     */
    public function replaceForTask(int $taskId, array $userIds): void;
}
