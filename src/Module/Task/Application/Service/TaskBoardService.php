<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\Service\TaskBoardServiceInterface;

final readonly class TaskBoardService implements TaskBoardServiceInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
        private TaskTypeRepositoryInterface $types,
        private TaskWorkspaceRepositoryInterface $workspaces,
    ) {
    }

    public function board(array $filters = []): array
    {
        /** @var list<Task> $items */
        $items = $this->tasks->findAll($filters);
        $types = $this->taskTypeMap();
        $workspaces = $this->workspaceNameMap();
        $columns = [];
        foreach (TaskStatus::cases() as $status) {
            $columns[$status->value] = [];
        }
        foreach ($items as $task) {
            $columns[$task->getStatus()->value][] = $this->present($task, $types, $workspaces);
        }
        foreach ($columns as &$column) {
            usort($column, static fn (array $a, array $b): int => [$a['boardPosition'], $a['id']] <=> [$b['boardPosition'], $b['id']]);
        }
        unset($column);

        return ['columns' => $columns, 'total' => count($items)];
    }

    /**
     * @param array<int, array{id: int|null, name: string, color: string|null, isActive: bool}> $types
     * @param array<int, string> $workspaces
     *
     * @return array<string, mixed>
     */
    private function present(Task $task, array $types, array $workspaces): array
    {
        $typeId = $task->getTypeId();
        $workspaceId = $task->getWorkspaceId();

        return [
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'description' => $task->getDescription(),
            'status' => $task->getStatus()->value,
            'priority' => $task->getPriority()->value,
            'dueDate' => $task->getDueDate()?->format('Y-m-d'),
            'assigneeId' => $task->getAssigneeId(),
            'projectId' => $task->getProjectId(),
            'counterpartyId' => $task->getCounterpartyId(),
            'documentId' => $task->getDocumentId(),
            'legalEntityId' => $task->getLegalEntityId(),
            'typeId' => $typeId,
            'taskTypeId' => $typeId,
            'taskType' => $typeId === null ? null : ($types[$typeId] ?? null),
            'workspaceId' => $workspaceId,
            'workspaceName' => $workspaceId === null ? null : ($workspaces[$workspaceId] ?? null),
            'boardPosition' => $task->getBoardPosition(),
            'completedAt' => $task->getCompletedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function workspaceNameMap(): array
    {
        $names = [];
        foreach ($this->workspaces->findAll() as $workspace) {
            $id = $workspace->getId();
            if ($id !== null) {
                $names[$id] = $workspace->getName();
            }
        }

        return $names;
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
