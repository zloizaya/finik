<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Service\TaskControlServiceInterface;
use DateTimeImmutable;

final readonly class TaskControlService implements TaskControlServiceInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
        private TaskTypeRepositoryInterface $types,
        private TaskStageRepositoryInterface $stages,
    ) {}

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
            if (in_array($task->getStatus(), [TaskStatus::Done, TaskStatus::Cancelled], true)) {
                return false;
            }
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
     * @param array<int, array{id: int|null, workspaceId: int, name: string, color: string|null, sortOrder: int}> $stages
     *
     * @return array<string, mixed>
     */
    private function present(Task $task, array $types, array $stages): array
    {
        $typeId = $task->getTypeId();
        $stageId = $task->getStageId();

        return [
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'status' => $task->getStatus()->value,
            'stageId' => $stageId,
            'stage' => $stageId === null ? null : ($stages[$stageId] ?? null),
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
     * @return list<array<string, mixed>>
     */
    private function presentItems(array $items): array
    {
        $types = $this->taskTypeMap();
        $stages = $this->stageMap();
        $result = [];
        foreach ($items as $task) {
            $result[] = $this->present($task, $types, $stages);
        }

        return $result;
    }

    /**
     * @return array<int, array{id: int|null, workspaceId: int, name: string, color: string|null, sortOrder: int}>
     */
    private function stageMap(): array
    {
        $stages = [];
        foreach ($this->stages->findAll() as $stage) {
            $id = $stage->getId();
            if ($id !== null) {
                $stages[$id] = $this->presentStage($stage);
            }
        }

        return $stages;
    }

    /**
     * @return array{id: int|null, workspaceId: int, name: string, color: string|null, sortOrder: int}
     */
    private function presentStage(TaskStage $stage): array
    {
        return [
            'id' => $stage->getId(),
            'workspaceId' => $stage->getWorkspaceId(),
            'name' => $stage->getName(),
            'color' => $stage->getColor(),
            'sortOrder' => $stage->getSortOrder(),
        ];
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
