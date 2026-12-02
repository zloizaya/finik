<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Exception\TaskTypeConflictException;
use App\Module\Task\Domain\Exception\TaskTypeNotFoundException;
use App\Module\Task\Domain\Exception\TaskTypeValidationException;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Service\TaskTypeServiceInterface;

use function array_key_exists;
use function is_string;
use function preg_match;
use function trim;

final class TaskTypeService implements TaskTypeServiceInterface
{
    private const ENTITY_TYPE = 'task_type';

    public function __construct(
        private readonly TaskTypeRepositoryInterface $types,
        private readonly TaskRepositoryInterface $tasks,
        private readonly AuditServiceInterface $auditService,
    ) {
    }

    public function findAll(bool $onlyActive = false): array
    {
        return $this->types->findAll($onlyActive);
    }

    public function findById(int $id): TaskType
    {
        return $this->types->findById($id) ?? throw TaskTypeNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): TaskType
    {
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            throw TaskTypeValidationException::invalidName();
        }
        if ($this->types->existsByName($name)) {
            throw TaskTypeConflictException::duplicateName($name);
        }

        $type = new TaskType(
            name: $name,
            color: $this->color($data['color'] ?? null),
            sortOrder: array_key_exists('sortOrder', $data)
                ? $data['sortOrder']
                : $this->types->maxSortOrder() + 1,
            isActive: array_key_exists('isActive', $data) ? $data['isActive'] : true,
        );
        $this->types->save($type);

        $this->auditService->log(self::ENTITY_TYPE, (string) $type->getId(), AuditAction::Create, $actorId);

        return $type;
    }

    public function update(int $id, array $data, ?int $actorId = null): TaskType
    {
        $type = $this->findById($id);
        $before = $this->snapshot($type);

        if (array_key_exists('name', $data)) {
            $name = trim($data['name']);
            if ($name === '') {
                throw TaskTypeValidationException::invalidName();
            }
            if ($this->types->existsByName($name, $id)) {
                throw TaskTypeConflictException::duplicateName($name);
            }
            $type->changeName($name);
        }
        if (array_key_exists('color', $data)) {
            $type->changeColor($this->color($data['color']));
        }
        if (array_key_exists('sortOrder', $data)) {
            $type->changeSortOrder($data['sortOrder']);
        }
        if (array_key_exists('isActive', $data)) {
            $type->setActive($data['isActive']);
        }

        $this->types->save($type);
        $changes = $this->auditService->diff($before, $this->snapshot($type));
        if ($changes !== []) {
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        return $type;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $type = $this->findById($id);
        $usageCount = $this->tasks->countByType($id);

        if ($usageCount > 0) {
            throw TaskTypeConflictException::inUse($id, $usageCount);
        }

        $this->types->delete($type);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    private function color(mixed $color): ?string
    {
        if ($color === null || $color === '') {
            return null;
        }

        if (!is_string($color) || preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            throw TaskTypeValidationException::invalidColor((string) $color);
        }

        return $color;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(TaskType $type): array
    {
        return [
            'name' => $type->getName(),
            'color' => $type->getColor(),
            'sortOrder' => $type->getSortOrder(),
            'isActive' => $type->isActive(),
        ];
    }
}
