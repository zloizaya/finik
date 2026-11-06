<?php

declare(strict_types=1);

namespace App\Module\Task\Infrastructure\Repository;

use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select\QueryBuilder;

final class CycleTaskRepository extends AbstractCycleRepository implements TaskRepositoryInterface
{
    protected function entityClass(): string
    {
        return Task::class;
    }

    public function findById(int $id): ?Task
    {
        /** @var Task|null $task */
        $task = $this->repository()->select()->where('id', $id)->where('deletedAt', null)->fetchOne();

        return $task;
    }

    public function findWithDeleted(int $id): ?Task
    {
        /** @var Task|null $task */
        $task = $this->repository()->select()->where('id', $id)->fetchOne();

        return $task;
    }

    public function findAll(array $filters = [], bool $includeDeleted = false): array
    {
        $select = $this->repository()->select();
        if (!$includeDeleted) {
            $select = $select->where('deletedAt', null);
        }
        foreach (['status', 'priority', 'assigneeId', 'projectId', 'counterpartyId', 'documentId', 'legalEntityId'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== null && $filters[$field] !== '') {
                $select = $select->where($field, $filters[$field]);
            }
        }
        if (isset($filters['dueFrom']) && $filters['dueFrom'] !== null) {
            $select = $select->where('dueDate', '>=', $filters['dueFrom']);
        }
        if (isset($filters['dueTo']) && $filters['dueTo'] !== null) {
            $select = $select->where('dueDate', '<=', $filters['dueTo']);
        }
        if (($filters['overdue'] ?? false) === true) {
            $select = $select->where('dueDate', '<', date('Y-m-d'))->where('status', 'not in', ['done', 'cancelled']);
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $q = '%' . $filters['q'] . '%';
            $select = $select->where(static function (QueryBuilder $query) use ($q): void {
                $query->where('title', 'like', $q)->orWhere('description', 'like', $q);
            });
        }
        /** @var list<Task> $items */
        $items = iterator_to_array($select->orderBy('status', 'ASC')->orderBy('boardPosition', 'ASC')->orderBy('id', 'ASC')->fetchAll(), false);

        return $items;
    }

    public function maxBoardPosition(string $status): int
    {
        /** @var Task|null $task */
        $task = $this->repository()->select()->where('status', $status)->orderBy('boardPosition', 'DESC')->limit(1)->fetchOne();

        return $task?->getBoardPosition() ?? -1;
    }

    public function findByStatusForUpdate(string $status): array
    {
        /** @var list<Task> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('status', $status)->orderBy('boardPosition', 'ASC')->orderBy('id', 'ASC')->forUpdate()->fetchAll(),
            false,
        );

        return $items;
    }

    public function save(Task $task): void
    {
        $this->persist($task);
    }

    public function delete(Task $task): void
    {
        $task->markDeleted();
        $this->persist($task);
    }
}
