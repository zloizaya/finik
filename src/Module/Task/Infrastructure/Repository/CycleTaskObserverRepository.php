<?php

declare(strict_types=1);

namespace App\Module\Task\Infrastructure\Repository;

use App\Module\Task\Domain\Entity\TaskObserver;
use App\Module\Task\Domain\Repository\TaskObserverRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function array_unique;
use function array_values;
use function iterator_to_array;

final class CycleTaskObserverRepository extends AbstractCycleRepository implements TaskObserverRepositoryInterface
{
    protected function entityClass(): string
    {
        return TaskObserver::class;
    }

    public function findByTaskId(int $taskId): array
    {
        /** @var list<TaskObserver> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('taskId', $taskId)
                ->orderBy('sortOrder', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findByTaskIds(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        /** @var list<TaskObserver> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('taskId', 'in', $taskIds)
                ->orderBy('taskId', 'ASC')
                ->orderBy('sortOrder', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );
        $result = [];
        foreach ($items as $item) {
            $result[$item->getTaskId()][] = $item;
        }

        return $result;
    }

    public function findTaskIdsByUserId(int $userId): array
    {
        /** @var list<TaskObserver> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('userId', $userId)
                ->orderBy('taskId', 'ASC')
                ->fetchAll(),
            false,
        );
        $ids = [];
        foreach ($items as $item) {
            $ids[] = $item->getTaskId();
        }

        return array_values(array_unique($ids));
    }

    public function replaceForTask(int $taskId, array $userIds): void
    {
        foreach ($this->findByTaskId($taskId) as $existing) {
            $this->deleteEntity($existing);
        }

        $entities = [];
        $position = 0;
        foreach (array_values(array_unique($userIds)) as $userId) {
            $entities[] = new TaskObserver($taskId, $userId, $position++);
        }
        if ($entities !== []) {
            $this->persistAll($entities);
        }
    }
}
