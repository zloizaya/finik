<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Repository\TaskAssigneeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskObserverRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\Service\TaskBoardServiceInterface;

use function array_filter;
use function array_map;
use function implode;
use function trim;

final readonly class TaskBoardService implements TaskBoardServiceInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
        private TaskTypeRepositoryInterface $types,
        private TaskWorkspaceRepositoryInterface $workspaces,
        private TaskStageRepositoryInterface $stages,
        private TaskAssigneeRepositoryInterface $taskAssignees,
        private TaskObserverRepositoryInterface $taskObservers,
        private UserRepositoryInterface $users,
    ) {}

    public function board(array $filters = []): array
    {
        /** @var list<Task> $items */
        $items = $this->tasks->findAll($filters);
        $types = $this->taskTypeMap();
        $workspaces = $this->workspaceNameMap();
        $stages = $this->stageMap();
        $assigneeIdsByTask = [];
        $taskIds = [];
        foreach ($items as $task) {
            $taskId = $task->getId();
            if ($taskId !== null) {
                $taskIds[] = $taskId;
            }
        }
        foreach ($this->taskAssignees->findByTaskIds($taskIds) as $taskId => $assignees) {
            $assigneeIdsByTask[$taskId] = array_map(
                static fn($assignee): int => $assignee->getUserId(),
                $assignees,
            );
        }
        $observerIdsByTask = [];
        foreach ($this->taskObservers->findByTaskIds($taskIds) as $taskId => $observers) {
            $observerIdsByTask[$taskId] = array_map(
                static fn($observer): int => $observer->getUserId(),
                $observers,
            );
        }
        $userNames = $this->userNameMap();

        $columns = [];
        $workspaceId = isset($filters['workspaceId']) ? (int) $filters['workspaceId'] : 0;
        if ($workspaceId > 0) {
            foreach ($this->stages->findByWorkspace($workspaceId) as $stage) {
                $id = $stage->getId();
                if ($id !== null) {
                    $columns[(string) $id] = [];
                }
            }
        }
        foreach ($items as $task) {
            $stageId = $task->getStageId();
            $key = $stageId !== null ? (string) $stageId : 'none';
            if (!isset($columns[$key])) {
                $columns[$key] = [];
            }
            $columns[$key][] = $this->present(
                $task,
                $types,
                $workspaces,
                $stages,
                $assigneeIdsByTask,
                $observerIdsByTask,
                $userNames,
            );
        }
        foreach ($columns as &$column) {
            usort($column, static fn(array $a, array $b): int => [$a['boardPosition'], $a['id']] <=> [$b['boardPosition'], $b['id']]);
        }
        unset($column);

        return ['columns' => $columns, 'total' => count($items)];
    }

    /**
     * @param array<int, array{id: int|null, name: string, color: string|null, isActive: bool}> $types
     * @param array<int, string> $workspaces
     * @param array<int, array{id: int|null, workspaceId: int, name: string, color: string|null, sortOrder: int}> $stages
     * @param array<int, list<int>> $assigneeIdsByTask
     * @param array<int, list<int>> $observerIdsByTask
     * @param array<int, string> $userNames
     *
     * @return array<string, mixed>
     */
    private function present(
        Task $task,
        array $types,
        array $workspaces,
        array $stages,
        array $assigneeIdsByTask,
        array $observerIdsByTask,
        array $userNames,
    ): array {
        $typeId = $task->getTypeId();
        $workspaceId = $task->getWorkspaceId();
        $stageId = $task->getStageId();
        $taskId = $task->getId();
        $assigneeIds = $taskId === null ? [] : ($assigneeIdsByTask[$taskId] ?? []);
        $assignees = [];
        foreach ($assigneeIds as $assigneeId) {
            $assignees[] = ['id' => $assigneeId, 'name' => $userNames[$assigneeId] ?? null];
        }
        $primaryAssigneeId = $assigneeIds[0] ?? $task->getAssigneeId();
        $primaryAssigneeName = $assignees[0]['name'] ?? ($primaryAssigneeId === null ? null : ($userNames[$primaryAssigneeId] ?? null));
        $managerId = $task->getManagerId();
        $observers = [];
        foreach ($taskId === null ? [] : ($observerIdsByTask[$taskId] ?? []) as $observerId) {
            $observers[] = ['id' => $observerId, 'name' => $userNames[$observerId] ?? null];
        }

        return [
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'description' => $task->getDescription(),
            'status' => $task->getStatus()->value,
            'stageId' => $stageId,
            'stage' => $stageId === null ? null : ($stages[$stageId] ?? null),
            'priority' => $task->getPriority()->value,
            'dueDate' => $task->getDueDate()?->format('Y-m-d'),
            'assigneeId' => $primaryAssigneeId,
            'assigneeName' => $primaryAssigneeName,
            'assignees' => $assignees,
            'managerId' => $managerId,
            'managerName' => $managerId === null ? null : ($userNames[$managerId] ?? null),
            'observers' => $observers,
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
    private function userNameMap(): array
    {
        $names = [];
        foreach ($this->users->findAll() as $user) {
            $id = $user->getId();
            if ($id !== null) {
                $names[$id] = $this->formatName($user);
            }
        }

        return $names;
    }

    private function formatName(User $user): string
    {
        $parts = array_filter(
            [$user->getLastName(), $user->getFirstName(), $user->getMiddleName()],
            static fn(?string $part): bool => $part !== null && trim($part) !== '',
        );
        $name = trim(implode(' ', $parts));

        return $name !== '' ? $name : $user->getEmail();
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
