<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Entity\TaskWorkspace;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Exception\TaskWorkspaceConflictException;
use App\Module\Task\Domain\Exception\TaskWorkspaceNotFoundException;
use App\Module\Task\Domain\Exception\TaskWorkspaceValidationException;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\Service\TaskWorkspaceServiceInterface;
use App\Module\Task\Domain\ValueObject\TaskStageDefaults;
use Cycle\Database\DatabaseInterface;

use function array_key_exists;
use function in_array;
use function is_string;
use function mb_strlen;
use function mb_strtolower;
use function preg_match;
use function trim;

final class TaskWorkspaceService implements TaskWorkspaceServiceInterface
{
    private const ENTITY_TYPE = 'task_workspace';

    public function __construct(
        private readonly TaskWorkspaceRepositoryInterface $workspaces,
        private readonly TaskRepositoryInterface $tasks,
        private readonly TaskStageRepositoryInterface $stages,
        private readonly AuditServiceInterface $auditService,
        private readonly DatabaseInterface $database,
    ) {}

    public function findAll(): array
    {
        return $this->workspaces->findAll();
    }

    public function findById(int $id): TaskWorkspace
    {
        return $this->workspaces->findById($id) ?? throw TaskWorkspaceNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): TaskWorkspace
    {
        $name = trim($data['name'] ?? '');
        if ($name === '' || mb_strlen($name) > 128) {
            throw TaskWorkspaceValidationException::invalidName();
        }
        if ($this->workspaces->existsByName($name)) {
            throw TaskWorkspaceConflictException::duplicateName($name);
        }

        $description = $this->description($data['description'] ?? null);
        $color = $this->color($data['color'] ?? null);
        $sortOrder = array_key_exists('sortOrder', $data)
            ? $data['sortOrder']
            : $this->workspaces->maxSortOrder() + 1;

        $workspace = $this->database->transaction(function () use ($name, $description, $color, $sortOrder): TaskWorkspace {
            $workspace = new TaskWorkspace(
                name: $name,
                description: $description,
                color: $color,
                sortOrder: $sortOrder,
                isDefault: false,
            );
            $this->workspaces->save($workspace);
            $workspaceId = $workspace->getId();
            if ($workspaceId === null) {
                throw new \RuntimeException('Failed to persist task workspace.');
            }

            $doneStageId = null;
            $cancelledStageId = null;
            foreach (TaskStageDefaults::definitions() as $definition) {
                $stage = new TaskStage(
                    $workspaceId,
                    $definition['name'],
                    $definition['sortOrder'],
                    $definition['color'],
                );
                $this->stages->save($stage);
                $stageName = mb_strtolower($definition['name']);
                if ($stageName === mb_strtolower(TaskStageDefaults::DONE_NAME)) {
                    $doneStageId = $stage->getId();
                }
                if ($stageName === mb_strtolower(TaskStageDefaults::CANCELLED_NAME)) {
                    $cancelledStageId = $stage->getId();
                }
            }
            $workspace->changeDoneStage($doneStageId);
            $workspace->changeCancelledStage($cancelledStageId);
            $this->workspaces->save($workspace);

            return $workspace;
        });

        $this->auditService->log(self::ENTITY_TYPE, (string) $workspace->getId(), AuditAction::Create, $actorId);

        return $workspace;
    }

    public function update(int $id, array $data, ?int $actorId = null): TaskWorkspace
    {
        $workspace = $this->findById($id);
        $before = $this->snapshot($workspace);
        $stagePointersChanged = false;

        if (array_key_exists('name', $data)) {
            $name = trim($data['name']);
            if ($name === '' || mb_strlen($name) > 128) {
                throw TaskWorkspaceValidationException::invalidName();
            }
            if ($this->workspaces->existsByName($name, $id)) {
                throw TaskWorkspaceConflictException::duplicateName($name);
            }
            $workspace->changeName($name);
        }
        if (array_key_exists('description', $data)) {
            $workspace->changeDescription($this->description($data['description']));
        }
        if (array_key_exists('color', $data)) {
            $workspace->changeColor($this->color($data['color']));
        }
        if (array_key_exists('sortOrder', $data)) {
            $workspace->changeSortOrder($data['sortOrder']);
        }
        if (array_key_exists('doneStageId', $data)) {
            $doneStageId = $this->stageId($data['doneStageId'], $id, 'doneStageId');
            if ($workspace->getDoneStageId() !== $doneStageId) {
                $workspace->changeDoneStage($doneStageId);
                $stagePointersChanged = true;
            }
        }
        if (array_key_exists('cancelledStageId', $data)) {
            $cancelledStageId = $this->stageId($data['cancelledStageId'], $id, 'cancelledStageId');
            if ($workspace->getCancelledStageId() !== $cancelledStageId) {
                $workspace->changeCancelledStage($cancelledStageId);
                $stagePointersChanged = true;
            }
        }

        $this->database->transaction(function () use ($workspace, $stagePointersChanged): void {
            $this->workspaces->save($workspace);
            if ($stagePointersChanged) {
                $this->resyncLegacyStatuses($workspace);
            }
        });

        $changes = $this->auditService->diff($before, $this->snapshot($workspace));
        if ($changes !== []) {
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        return $workspace;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $workspace = $this->findById($id);

        if ($workspace->isDefault()) {
            throw TaskWorkspaceConflictException::defaultCannotBeDeleted();
        }

        $usageCount = $this->tasks->countByWorkspace($id);
        if ($usageCount > 0) {
            throw TaskWorkspaceConflictException::inUse($id, $usageCount);
        }

        $this->workspaces->delete($workspace);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    private function stageId(mixed $value, int $workspaceId, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $stageId = null;
        if (is_int($value)) {
            $stageId = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $stageId = (int) $value;
        }
        if ($stageId === null || $stageId < 1) {
            throw TaskWorkspaceValidationException::invalidStage($field);
        }
        $stage = $this->stages->findById($stageId);
        if ($stage === null || $stage->getWorkspaceId() !== $workspaceId) {
            throw TaskWorkspaceValidationException::invalidStage($field);
        }

        return $stageId;
    }

    private function resyncLegacyStatuses(TaskWorkspace $workspace): void
    {
        $workspaceId = $workspace->getId();
        if ($workspaceId === null) {
            return;
        }
        $stages = $this->stages->findByWorkspace($workspaceId);
        $firstStageId = $stages === [] ? null : $stages[0]->getId();
        $doneStageId = $workspace->getDoneStageId();
        $cancelledStageId = $workspace->getCancelledStageId();

        foreach ($this->tasks->findByWorkspace($workspaceId) as $task) {
            $stageId = $task->getStageId();
            if ($stageId !== null && $stageId === $doneStageId) {
                $target = TaskStatus::Done;
            } elseif ($stageId !== null && $stageId === $cancelledStageId) {
                $target = TaskStatus::Cancelled;
            } elseif (in_array($task->getStatus(), [TaskStatus::Done, TaskStatus::Cancelled], true)) {
                $target = $firstStageId !== null && $stageId === $firstStageId
                    ? TaskStatus::Todo
                    : TaskStatus::InProgress;
            } else {
                continue;
            }

            if ($task->getStatus() !== $target) {
                $task->changeStatus($target);
                $this->tasks->save($task);
            }
        }
    }

    private function description(mixed $description): ?string
    {
        if ($description === null) {
            return null;
        }
        if (!is_string($description) || mb_strlen($description) > 500) {
            throw TaskWorkspaceValidationException::invalidDescription();
        }
        $description = trim($description);

        return $description === '' ? null : $description;
    }

    private function color(mixed $color): ?string
    {
        if ($color === null || $color === '') {
            return null;
        }
        if (!is_string($color) || preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            throw TaskWorkspaceValidationException::invalidColor((string) $color);
        }

        return $color;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(TaskWorkspace $workspace): array
    {
        return [
            'name' => $workspace->getName(),
            'description' => $workspace->getDescription(),
            'color' => $workspace->getColor(),
            'sortOrder' => $workspace->getSortOrder(),
            'doneStageId' => $workspace->getDoneStageId(),
            'cancelledStageId' => $workspace->getCancelledStageId(),
        ];
    }
}
