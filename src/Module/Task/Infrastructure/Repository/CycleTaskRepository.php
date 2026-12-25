<?php

declare(strict_types=1);

namespace App\Module\Task\Infrastructure\Repository;

use App\Module\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Enum\TaskPriority;
use App\Module\Task\Domain\Repository\TaskAssigneeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskObserverRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select\QueryBuilder;

use function array_slice;
use function ceil;
use function count;
use function implode;
use function iterator_to_array;
use function max;
use function min;
use function usort;

final class CycleTaskRepository extends AbstractCycleRepository implements TaskRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
        private readonly TaskAssigneeRepositoryInterface $taskAssignees,
        private readonly TaskObserverRepositoryInterface $taskObservers,
        private readonly ProjectMemberRepositoryInterface $projectMembers,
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

    public function countByType(int $typeId): int
    {
        return $this->repository()
            ->select()
            ->where('type_id', $typeId)
            ->where('deletedAt', null)
            ->count();
    }

    public function countByWorkspace(int $workspaceId): int
    {
        return $this->repository()
            ->select()
            ->where('workspace_id', $workspaceId)
            ->where('deletedAt', null)
            ->count();
    }

    public function countByStage(int $stageId): int
    {
        return $this->repository()
            ->select()
            ->where('stage_id', $stageId)
            ->where('deletedAt', null)
            ->count();
    }

    public function findByWorkspace(int $workspaceId): array
    {
        /** @var list<Task> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('workspace_id', $workspaceId)
                ->where('deletedAt', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findAll(array $filters = [], bool $includeDeleted = false): array
    {
        $select = $this->repository()->select();
        if (!$includeDeleted) {
            $select = $select->where('deletedAt', null);
        }
        foreach (['status', 'stageId', 'priority', 'managerId', 'projectId', 'counterpartyId', 'documentId', 'entityType', 'entityId', 'typeId', 'workspaceId'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $select = $select->where($field, $filters[$field]);
            }
        }
        if (isset($filters['assigneeId']) && $filters['assigneeId'] !== '') {
            $assigneeId = (int) $filters['assigneeId'];
            $assignedTaskIds = $this->taskAssignees->findTaskIdsByUserId($assigneeId);
            $select = $select->where(static function (QueryBuilder $query) use ($assigneeId, $assignedTaskIds): void {
                $query->where('assigneeId', $assigneeId);
                if ($assignedTaskIds !== []) {
                    $query->orWhere('id', 'in', $assignedTaskIds);
                }
            });
        }
        if (isset($filters['observerId']) && $filters['observerId'] !== '') {
            $observedTaskIds = $this->taskObservers->findTaskIdsByUserId((int) $filters['observerId']);
            if ($observedTaskIds === []) {
                $select = $select->where('id', 0);
            } else {
                $select = $select->where('id', 'in', $observedTaskIds);
            }
        }
        if (isset($filters['legalEntityId']) && $filters['legalEntityId'] !== '') {
            $legalEntityId = (int) $filters['legalEntityId'];
            $select = $select->where(static function (QueryBuilder $query) use ($legalEntityId): void {
                $query->where('legalEntityId', $legalEntityId)->orWhere('legalEntityId', null);
            });
        }
        foreach (['visibleToUserId', 'mineUserId'] as $visibilityFilter) {
            if (!isset($filters[$visibilityFilter]) || $filters[$visibilityFilter] === '') {
                continue;
            }
            $userId = (int) $filters[$visibilityFilter];
            $projectIds = $this->projectMembers->findProjectIdsByUser($userId);
            $assignedTaskIds = $this->taskAssignees->findTaskIdsByUserId($userId);
            $observedTaskIds = $this->taskObservers->findTaskIdsByUserId($userId);
            $select = $select->where(static function (QueryBuilder $query) use ($userId, $projectIds, $assignedTaskIds, $observedTaskIds): void {
                $query->where('assigneeId', $userId)->orWhere('authorId', $userId)->orWhere('managerId', $userId);
                if ($projectIds !== []) {
                    $query->orWhere('projectId', 'in', $projectIds);
                }
                if ($assignedTaskIds !== []) {
                    $query->orWhere('id', 'in', $assignedTaskIds);
                }
                if ($observedTaskIds !== []) {
                    $query->orWhere('id', 'in', $observedTaskIds);
                }
            });
        }
        if (isset($filters['assigneeUserId']) && $filters['assigneeUserId'] !== '') {
            $userId = (int) $filters['assigneeUserId'];
            $projectIds = $this->projectMembers->findProjectIdsByUser($userId);
            $assignedTaskIds = $this->taskAssignees->findTaskIdsByUserId($userId);
            $observedTaskIds = $this->taskObservers->findTaskIdsByUserId($userId);
            $select = $select->where(static function (QueryBuilder $query) use ($userId, $projectIds, $assignedTaskIds, $observedTaskIds): void {
                $query->where('assigneeId', $userId)->orWhere('managerId', $userId);
                if ($projectIds !== []) {
                    $query->orWhere('projectId', 'in', $projectIds);
                }
                if ($assignedTaskIds !== []) {
                    $query->orWhere('id', 'in', $assignedTaskIds);
                }
                if ($observedTaskIds !== []) {
                    $query->orWhere('id', 'in', $observedTaskIds);
                }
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

    public function findPage(
        array $filters,
        PaginationParams $params,
        string $sort = 'dueDate',
        string $direction = 'asc',
        bool $includeDeleted = false,
    ): PaginatedResult {
        /** @var list<Task> $items */
        $items = $this->findAll($filters, $includeDeleted);

        /** @var array<string, int> $priorityRank */
        $priorityRank = [
            TaskPriority::Low->value => 1,
            TaskPriority::Normal->value => 2,
            TaskPriority::High->value => 3,
            TaskPriority::Urgent->value => 4,
        ];

        usort($items, static function (Task $left, Task $right) use ($sort, $direction, $priorityRank): int {
            if ($sort === 'dueDate') {
                $leftDue = $left->getDueDate();
                $rightDue = $right->getDueDate();
                // Задачи без срока всегда в конце — независимо от направления.
                if ($leftDue === null || $rightDue === null) {
                    if ($leftDue === null && $rightDue === null) {
                        return ($left->getId() ?? 0) <=> ($right->getId() ?? 0);
                    }

                    return $leftDue === null ? 1 : -1;
                }
                $cmp = $leftDue->format('Y-m-d') <=> $rightDue->format('Y-m-d');
            } elseif ($sort === 'priority') {
                $cmp = ($priorityRank[$left->getPriority()->value] ?? 0)
                    <=> ($priorityRank[$right->getPriority()->value] ?? 0);
            } else {
                $cmp = $left->getCreatedAt() <=> $right->getCreatedAt();
            }

            if ($cmp === 0) {
                return ($left->getId() ?? 0) <=> ($right->getId() ?? 0);
            }

            return $direction === 'desc' ? -$cmp : $cmp;
        });

        $total = count($items);
        $lastPage = max(1, (int) ceil($total / $params->perPage));
        $page = min($params->page, $lastPage);
        $offset = ($page - 1) * $params->perPage;

        /** @var list<Task> $slice */
        $slice = array_slice($items, $offset, $params->perPage);

        return new PaginatedResult($slice, $total, $page, $params->perPage);
    }

    public function maxBoardPosition(int $stageId): int
    {
        /** @var Task|null $task */
        $task = $this->repository()->select()->where('stage_id', $stageId)->orderBy('boardPosition', 'DESC')->limit(1)->fetchOne();

        return $task?->getBoardPosition() ?? -1;
    }

    public function findByStageForUpdate(int $stageId): array
    {
        /** @var list<Task> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('stage_id', $stageId)->orderBy('boardPosition', 'ASC')->orderBy('id', 'ASC')->forUpdate()->fetchAll(),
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
