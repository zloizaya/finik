<?php

declare(strict_types=1);

namespace App\Module\Task\Infrastructure\Repository;

use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select\QueryBuilder;

use function implode;
use function iterator_to_array;

final class CycleTaskRepository extends AbstractCycleRepository implements TaskRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
    }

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

    public function findByEntity(string $entityType, int $entityId): array
    {
        /** @var list<Task> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deletedAt', null)
                ->where('entityType', $entityType)
                ->where('entityId', $entityId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function countOpenByEntity(string $entityType, array $entityIds): array
    {
        if ($entityIds === []) {
            return [];
        }

        $params = ['entityType' => $entityType];
        $placeholders = [];

        foreach ($entityIds as $index => $entityId) {
            $key = 'entityId' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $entityId;
        }

        $sql = 'SELECT entity_id, COUNT(*)::int AS count '
            . 'FROM tasks '
            . 'WHERE entity_type = :entityType '
            . 'AND entity_id IN (' . implode(', ', $placeholders) . ') '
            . "AND deleted_at IS NULL AND status NOT IN ('done', 'cancelled') "
            . 'GROUP BY entity_id';

        /** @var list<array{entity_id: int|string, count: int|string}> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['entity_id']] = (int) $row['count'];
        }

        return $result;
    }

    public function findAll(array $filters = [], bool $includeDeleted = false): array
    {
        $select = $this->repository()->select();
        if (!$includeDeleted) {
            $select = $select->where('deletedAt', null);
        }
        foreach (['status', 'priority', 'assigneeId', 'projectId', 'counterpartyId', 'documentId', 'entityType', 'entityId'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $select = $select->where($field, $filters[$field]);
            }
        }
        if (isset($filters['legalEntityId']) && $filters['legalEntityId'] !== '') {
            $legalEntityId = (int) $filters['legalEntityId'];
            $select = $select->where(static function (QueryBuilder $query) use ($legalEntityId): void {
                $query->where('legalEntityId', $legalEntityId)->orWhere('legalEntityId', null);
            });
        }
        if (isset($filters['dueFrom'])) {
            $select = $select->where('dueDate', '>=', $filters['dueFrom']);
        }
        if (isset($filters['dueTo'])) {
            $select = $select->where('dueDate', '<=', $filters['dueTo']);
        }
        if (($filters['overdue'] ?? false) === true) {
            $select = $select->where('dueDate', '<', date('Y-m-d'))->where('status', 'not in', ['done', 'cancelled']);
        }
        $term = $filters['q'] ?? null;
        if (is_string($term) && $term !== '') {
            $q = '%' . $term . '%';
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
