<?php

declare(strict_types=1);

namespace App\Module\Task\Infrastructure\Repository;

use App\Module\Task\Domain\Entity\TaskAssignee;
use App\Module\Task\Domain\Repository\TaskAssigneeRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function array_unique;
use function array_values;
use function iterator_to_array;

final class CycleTaskAssigneeRepository extends AbstractCycleRepository implements TaskAssigneeRepositoryInterface
{
    protected function entityClass(): string
    {
        return TaskAssignee::class;
    }

    public function findByTaskId(int $taskId): array
    {
        /** @var list<TaskAssignee> $items */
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

        /** @var list<TaskAssignee> $items */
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
        /** @var list<TaskAssignee> $items */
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
            $entities[] = new TaskAssignee($taskId, $userId, $position++);
        }
        if ($entities !== []) {
            $this->persistAll($entities);
        }
    }
}
