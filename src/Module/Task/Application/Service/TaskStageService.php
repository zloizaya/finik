<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Exception\TaskStageConflictException;
use App\Module\Task\Domain\Exception\TaskStageNotFoundException;
use App\Module\Task\Domain\Exception\TaskStageValidationException;
use App\Module\Task\Domain\Exception\TaskWorkspaceNotFoundException;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\Service\TaskStageServiceInterface;
use Cycle\Database\DatabaseInterface;

use function array_key_exists;
use function array_unique;
use function array_values;
use function is_string;
use function mb_strlen;
use function preg_match;
use function sort;
use function trim;

final class TaskStageService implements TaskStageServiceInterface
{
    private const ENTITY_TYPE = 'task_stage';

    public function __construct(
        private readonly TaskStageRepositoryInterface $stages,
        private readonly TaskWorkspaceRepositoryInterface $workspaces,
        private readonly TaskRepositoryInterface $tasks,
        private readonly AuditServiceInterface $auditService,
        private readonly DatabaseInterface $database,
    ) {}

    public function findAllByWorkspace(int $workspaceId): array
    {
        if ($this->workspaces->findById($workspaceId) === null) {
            throw TaskWorkspaceNotFoundException::forId($workspaceId);
        }

        return $this->stages->findByWorkspace($workspaceId);
    }

    public function findById(int $id): TaskStage
    {
        return $this->stages->findById($id) ?? throw TaskStageNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): TaskStage
    {
        $workspaceId = $data['workspaceId'] ?? 0;
        $workspace = $workspaceId > 0 ? $this->workspaces->findById($workspaceId) : null;
        if ($workspace === null) {
            throw TaskStageValidationException::invalidWorkspace();
        }

        $name = trim($data['name'] ?? '');
        if ($name === '' || mb_strlen($name) > 128) {
            throw TaskStageValidationException::invalidName();
        }
        if ($this->stages->existsByName($workspaceId, $name)) {
            throw TaskStageConflictException::duplicateName($workspaceId, $name);
        }

        $stage = new TaskStage(
            $workspaceId,
            $name,
            array_key_exists('sortOrder', $data)
                ? $data['sortOrder']
                : $this->stages->maxSortOrder($workspaceId) + 10,
            array_key_exists('color', $data)
                ? $this->color($data['color'])
                : TaskStage::DEFAULT_COLOR,
        );
        $this->stages->save($stage);
        $this->auditService->log(self::ENTITY_TYPE, (string) $stage->getId(), AuditAction::Create, $actorId);

        return $stage;
    }

    public function update(int $id, array $data, ?int $actorId = null): TaskStage
    {
        $stage = $this->findById($id);
        $before = $this->snapshot($stage);

        if (array_key_exists('name', $data)) {
            $name = trim($data['name']);
            if ($name === '' || mb_strlen($name) > 128) {
                throw TaskStageValidationException::invalidName();
            }
            if ($this->stages->existsByName($stage->getWorkspaceId(), $name, $id)) {
                throw TaskStageConflictException::duplicateName($stage->getWorkspaceId(), $name);
            }
            $stage->changeName($name);
        }
        if (array_key_exists('color', $data)) {
            $stage->changeColor($this->color($data['color']));
        }
        if (array_key_exists('sortOrder', $data)) {
            $stage->changeSortOrder($data['sortOrder']);
        }

        $this->stages->save($stage);
        $changes = $this->auditService->diff($before, $this->snapshot($stage));
        if ($changes !== []) {
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        return $stage;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $stage = $this->findById($id);
        $workspaceId = $stage->getWorkspaceId();

        if ($this->stages->countByWorkspace($workspaceId) <= 1) {
            throw TaskStageConflictException::cannotDeleteLastStage($workspaceId);
        }
        $usageCount = $this->tasks->countByStage($id);
        if ($usageCount > 0) {
            throw TaskStageConflictException::inUse($id, $usageCount);
        }

        $this->database->transaction(function () use ($stage, $id, $workspaceId): void {
            $workspace = $this->workspaces->findById($workspaceId);
            if ($workspace !== null) {
                $changed = false;
                if ($workspace->getDoneStageId() === $id) {
                    $workspace->changeDoneStage(null);
                    $changed = true;
                }
                if ($workspace->getCancelledStageId() === $id) {
                    $workspace->changeCancelledStage(null);
                    $changed = true;
                }
                if ($changed) {
                    $this->workspaces->save($workspace);
                }
            }
            $this->stages->delete($stage);
        });
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    public function reorder(int $workspaceId, array $stageIds, ?int $actorId = null): array
    {
        if ($this->workspaces->findById($workspaceId) === null) {
            throw TaskWorkspaceNotFoundException::forId($workspaceId);
        }
        $stages = $this->stages->findByWorkspace($workspaceId);
        $existingIds = [];
        foreach ($stages as $stage) {
            $existingIds[] = (int) $stage->getId();
        }

        $requested = array_values(array_unique($stageIds));
        sort($existingIds);
        sort($requested);
        if ($existingIds !== $requested) {
            throw TaskStageValidationException::invalidStageIds();
        }

        $this->database->transaction(function () use ($stages, $stageIds): void {
            $byId = [];
            foreach ($stages as $stage) {
                $byId[(int) $stage->getId()] = $stage;
            }
            foreach ($stageIds as $sortOrder => $stageId) {
                $stage = $byId[$stageId];
                $stage->changeSortOrder(($sortOrder + 1) * 10);
                $this->stages->save($stage);
            }
        });
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $workspaceId,
            AuditAction::Update,
            $actorId,
            ['action' => 'task_stage.reorder', 'stageIds' => $stageIds],
        );

        return $this->stages->findByWorkspace($workspaceId);
    }

    private function color(mixed $color): ?string
    {
        if ($color === null || $color === '') {
            return null;
        }
        if (!is_string($color) || preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            throw TaskStageValidationException::invalidColor((string) $color);
        }

        return $color;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(TaskStage $stage): array
    {
        return [
            'name' => $stage->getName(),
            'color' => $stage->getColor(),
            'sortOrder' => $stage->getSortOrder(),
        ];
    }
}
