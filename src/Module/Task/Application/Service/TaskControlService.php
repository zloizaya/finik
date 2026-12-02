<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Service\TaskControlServiceInterface;
use DateTimeImmutable;

final readonly class TaskControlService implements TaskControlServiceInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
        private TaskTypeRepositoryInterface $types,
    ) {
    }

    public function overdueReport(?string $asOf = null, ?int $visibleToUserId = null): array
    {
        $date = $asOf ?? (new DateTimeImmutable('today'))->format('Y-m-d');
        $filters = ['overdue' => true];
        $this->applyVisibility($filters, $visibleToUserId);
        /** @var list<Task> $items */
        $items = array_values(array_filter(
            $this->tasks->findAll($filters),
            static function (Task $task) use ($date): bool {
                $due = $task->getDueDate();
                return $due !== null && $due->format('Y-m-d') < $date;
            },
        ));

        return ['items' => $this->presentItems($items), 'total' => count($items)];
    }

    public function staleTasksReport(int $days = 7, ?int $visibleToUserId = null): array
    {
        $threshold = new DateTimeImmutable('-' . max(1, $days) . ' days');
        $filters = [];
        $this->applyVisibility($filters, $visibleToUserId);
        /** @var list<Task> $items */
        $items = array_values(array_filter($this->tasks->findAll($filters), static function (Task $task) use ($threshold): bool {
            if (in_array($task->getStatus(), [TaskStatus::Done, TaskStatus::Cancelled], true)) return false;
            return ($task->getUpdatedAt() ?? $task->getCreatedAt()) < $threshold;
        }));

        return ['items' => $this->presentItems($items), 'total' => count($items)];
    }

    public function dueSoon(int $days = 3, ?string $asOf = null, ?int $visibleToUserId = null): array
    {
        $from = $asOf ?? (new DateTimeImmutable('today'))->format('Y-m-d');
        $to = (new DateTimeImmutable($from))->modify('+' . max(1, $days) . ' days')->format('Y-m-d');
        $filters = ['dueFrom' => $from, 'dueTo' => $to];
        $this->applyVisibility($filters, $visibleToUserId);
        /** @var list<Task> $items */
        $items = array_values(array_filter($this->tasks->findAll($filters), static function (Task $task): bool {
            return !in_array($task->getStatus(), [TaskStatus::Done, TaskStatus::Cancelled], true);
        }));

        return ['items' => $this->presentItems($items), 'total' => count($items)];
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyVisibility(array &$filters, ?int $visibleToUserId): void
    {
        if ($visibleToUserId !== null) {
            $filters['visibleToUserId'] = $visibleToUserId;
        }
    }

    /**
     * @param array<int, array{id: int|null, name: string, color: string|null, isActive: bool}> $types
     *
     * @return array{id: ?int, title: string, status: string, priority: string, dueDate: ?string, assigneeId: ?int, taskTypeId: ?int, taskType: array{id: int|null, name: string, color: string|null, isActive: bool}|null}
     */
    private function present(Task $task, array $types): array
    {
        $typeId = $task->getTypeId();

        return [
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'status' => $task->getStatus()->value,
            'priority' => $task->getPriority()->value,
            'dueDate' => $task->getDueDate()?->format('Y-m-d'),
            'assigneeId' => $task->getAssigneeId(),
            'taskTypeId' => $typeId,
            'taskType' => $typeId === null ? null : ($types[$typeId] ?? null),
        ];
    }

    /**
     * @param array<Task> $items
     *
     * @return list<array{id: ?int, title: string, status: string, priority: string, dueDate: ?string, assigneeId: ?int, taskTypeId: ?int, taskType: array{id: int|null, name: string, color: string|null, isActive: bool}|null}>
     */
    private function presentItems(array $items): array
    {
        $types = $this->taskTypeMap();
        $result = [];
        foreach ($items as $task) {
            $result[] = $this->present($task, $types);
        }

        return $result;
    }

    /**
     * @return array<int, array{id: int|null, name: string, color: string|null, isActive: bool}>
     */
    private function taskTypeMap(): array
    {
        $types = [];
        foreach ($this->types->findAll() as $type) {
            $id = $type->getId();
            if ($id !== null) {
                $types[$id] = $this->presentTaskType($type);
            }
        }

        return $types;
    }

    /**
     * @return array{id: int|null, name: string, color: string|null, isActive: bool}
     */
    private function presentTaskType(TaskType $type): array
    {
        return [
            'id' => $type->getId(),
            'name' => $type->getName(),
            'color' => $type->getColor(),
            'isActive' => $type->isActive(),
        ];
    }
}
