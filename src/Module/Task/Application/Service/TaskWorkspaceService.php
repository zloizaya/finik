<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Task\Domain\Entity\TaskWorkspace;
use App\Module\Task\Domain\Exception\TaskWorkspaceConflictException;
use App\Module\Task\Domain\Exception\TaskWorkspaceNotFoundException;
use App\Module\Task\Domain\Exception\TaskWorkspaceValidationException;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\Service\TaskWorkspaceServiceInterface;

use function array_key_exists;
use function is_string;
use function mb_strlen;
use function preg_match;
use function trim;

final class TaskWorkspaceService implements TaskWorkspaceServiceInterface
{
    private const ENTITY_TYPE = 'task_workspace';

    public function __construct(
        private readonly TaskWorkspaceRepositoryInterface $workspaces,
        private readonly TaskRepositoryInterface $tasks,
        private readonly AuditServiceInterface $auditService,
    ) {
    }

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

        $workspace = new TaskWorkspace(
            name: $name,
            description: $this->description($data['description'] ?? null),
            color: $this->color($data['color'] ?? null),
            sortOrder: array_key_exists('sortOrder', $data)
                ? $data['sortOrder']
                : $this->workspaces->maxSortOrder() + 1,
            isDefault: false,
        );
        $this->workspaces->save($workspace);

        $this->auditService->log(self::ENTITY_TYPE, (string) $workspace->getId(), AuditAction::Create, $actorId);

        return $workspace;
    }

    public function update(int $id, array $data, ?int $actorId = null): TaskWorkspace
    {
        $workspace = $this->findById($id);
        $before = $this->snapshot($workspace);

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

        $this->workspaces->save($workspace);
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
        ];
    }
}
