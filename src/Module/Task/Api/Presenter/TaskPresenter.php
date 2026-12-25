<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Task\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Repository\TaskAssigneeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskObserverRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;

use function array_filter;
use function array_key_exists;
use function implode;
use function trim;

/**
 * Задача для API. Поля исполнителя/автора — аддитивные: старые клиенты
 * продолжают работать, а карточка проекта не зависит от admin-only `/users`.
 *
 * @implements PresenterInterface<Task>
 */
final class TaskPresenter implements PresenterInterface
{
    /** @var array<int, string>|null */
    private ?array $userNames = null;
    /** @var array<int, array{id: int|null, name: string, color: string|null, isActive: bool}>|null */
    private ?array $taskTypes = null;
    /** @var array<int, string>|null */
    private ?array $workspaceNames = null;
    /** @var array<int, array{id: int|null, workspaceId: int, name: string, color: string|null, sortOrder: int}>|null */
    private ?array $taskStages = null;
    /** @var array<int, list<int>> */
    private array $taskAssigneeIds = [];
    /** @var array<int, list<int>> */
    private array $taskObserverIds = [];

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly TaskTypeRepositoryInterface $types,
        private readonly TaskWorkspaceRepositoryInterface $workspaces,
        private readonly TaskStageRepositoryInterface $stages,
        private readonly TaskAssigneeRepositoryInterface $taskAssignees,
        private readonly TaskObserverRepositoryInterface $taskObservers,
    ) {}

    /**
     * Предзагрузка исполнителей и наблюдателей для списка задач (без N+1).
     *
     * @param iterable<Task> $tasks
     */
    public function preload(iterable $tasks): void
    {
        $missingAssignees = [];
        $missingObservers = [];
        foreach ($tasks as $task) {
            $taskId = $task->getId();
            if ($taskId === null) {
                continue;
            }
            if (!array_key_exists($taskId, $this->taskAssigneeIds)) {
                $missingAssignees[$taskId] = $taskId;
            }
            if (!array_key_exists($taskId, $this->taskObserverIds)) {
                $missingObservers[$taskId] = $taskId;
            }
        }
        if ($missingAssignees !== []) {
            $map = $this->taskAssignees->findByTaskIds(array_values($missingAssignees));
            foreach ($missingAssignees as $taskId) {
                $this->taskAssigneeIds[$taskId] = [];
                foreach ($map[$taskId] ?? [] as $assignee) {
                    $this->taskAssigneeIds[$taskId][] = $assignee->getUserId();
                }
            }
        }
        if ($missingObservers !== []) {
            $map = $this->taskObservers->findByTaskIds(array_values($missingObservers));
            foreach ($missingObservers as $taskId) {
                $this->taskObserverIds[$taskId] = [];
                foreach ($map[$taskId] ?? [] as $observer) {
                    $this->taskObserverIds[$taskId][] = $observer->getUserId();
                }
            }
        }
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Task) {
            return [];
        }
        $assigneeIds = $this->assigneeIds($value);
        $assignees = [];
        foreach ($assigneeIds as $assigneeId) {
            $assignees[] = ['id' => $assigneeId, 'name' => $this->userName($assigneeId)];
        }
        $primaryAssigneeId = $assigneeIds[0] ?? $value->getAssigneeId();
        $primaryAssigneeName = $assignees[0]['name'] ?? $this->userName($value->getAssigneeId());
        $managerId = $value->getManagerId();
        $observers = [];
        foreach ($this->observerIds($value) as $observerId) {
            $observers[] = ['id' => $observerId, 'name' => $this->userName($observerId)];
        }

        return [
            'id' => $value->getId(),
            'title' => $value->getTitle(),
            'description' => $value->getDescription(),
            'status' => $value->getStatus()->value,
            'stageId' => $value->getStageId(),
            'stage' => $this->stage($value->getStageId()),
            'priority' => $value->getPriority()->value,
            'dueDate' => $value->getDueDate()?->format('Y-m-d'),
            'completedAt' => $value->getCompletedAt()?->format(DATE_ATOM),
            'assigneeId' => $primaryAssigneeId,
            'assigneeName' => $primaryAssigneeName,
            'assignees' => $assignees,
            'managerId' => $managerId,
            'managerName' => $this->userName($managerId),
            'observers' => $observers,
            'authorId' => $value->getAuthorId(),
            'authorName' => $this->userName($value->getAuthorId()),
            'projectId' => $value->getProjectId(),
            'counterpartyId' => $value->getCounterpartyId(),
            'documentId' => $value->getDocumentId(),
            'legalEntityId' => $value->getLegalEntityId(),
            'entityType' => $value->getEntityType(),
            'entityId' => $value->getEntityId(),
            'typeId' => $value->getTypeId(),
            'taskTypeId' => $value->getTypeId(),
            'taskType' => $this->taskType($value->getTypeId()),
            'workspaceId' => $value->getWorkspaceId(),
            'workspaceName' => $this->workspaceName($value->getWorkspaceId()),
            'boardPosition' => $value->getBoardPosition(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $value->getDeletedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * @return list<int>
     */
    private function assigneeIds(Task $task): array
    {
        $taskId = $task->getId();
        if ($taskId === null) {
            return [];
        }
        if (!array_key_exists($taskId, $this->taskAssigneeIds)) {
            $this->preload([$task]);
        }

        return $this->taskAssigneeIds[$taskId] ?? [];
    }

    /**
     * @return list<int>
     */
    private function observerIds(Task $task): array
    {
        $taskId = $task->getId();
        if ($taskId === null) {
            return [];
        }
        if (!array_key_exists($taskId, $this->taskObserverIds)) {
            $this->preload([$task]);
        }

        return $this->taskObserverIds[$taskId] ?? [];
    }

    private function userName(?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $names = $this->userNames ?? $this->loadUserNames();

        return $names[$userId] ?? null;
    }

    /**
     * @return array{id: int|null, name: string, color: string|null, isActive: bool}|null
     */
    private function taskType(?int $typeId): ?array
    {
        if ($typeId === null) {
            return null;
        }

        $types = $this->taskTypes ?? $this->loadTaskTypes();

        return $types[$typeId] ?? null;
    }

    /**
     * @return array{id: int|null, workspaceId: int, name: string, color: string|null, sortOrder: int}|null
     */
    private function stage(?int $stageId): ?array
    {
        if ($stageId === null) {
            return null;
        }

        $stages = $this->taskStages ?? $this->loadTaskStages();

        return $stages[$stageId] ?? null;
    }

    /**
     * @return array<int, array{id: int|null, workspaceId: int, name: string, color: string|null, sortOrder: int}>
     */
    private function loadTaskStages(): array
    {
        $stages = [];
        foreach ($this->stages->findAll() as $stage) {
            $id = $stage->getId();
            if ($id !== null) {
                $stages[$id] = $this->presentStage($stage);
            }
        }
        $this->taskStages = $stages;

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

    private function workspaceName(?int $workspaceId): ?string
    {
        if ($workspaceId === null) {
            return null;
        }

        if ($this->workspaceNames === null) {
            $this->workspaceNames = [];
            foreach ($this->workspaces->findAll() as $workspace) {
                $id = $workspace->getId();
                if ($id !== null) {
                    $this->workspaceNames[$id] = $workspace->getName();
                }
            }
        }

        return $this->workspaceNames[$workspaceId] ?? null;
    }

    /**
     * @return array<int, array{id: int|null, name: string, color: string|null, isActive: bool}>
     */
    private function loadTaskTypes(): array
    {
        $types = [];
        foreach ($this->types->findAll() as $type) {
            $id = $type->getId();
            if ($id !== null) {
                $types[$id] = $this->presentTaskType($type);
            }
        }
        $this->taskTypes = $types;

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

    /**
     * @return array<int, string>
     */
    private function loadUserNames(): array
    {
        $names = [];
        foreach ($this->users->findAll() as $user) {
            $id = $user->getId();
            if ($id !== null) {
                $names[$id] = $this->formatName($user);
            }
        }
        $this->userNames = $names;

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
}
