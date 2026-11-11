<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Exception\DealConflictException;
use App\Module\Deal\Domain\Exception\DealTypeNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Deal\Domain\Service\DealTypeServiceInterface;

use function array_key_exists;
use function is_string;
use function preg_match;
use function trim;

final class DealTypeService implements DealTypeServiceInterface
{
    private const ENTITY_TYPE = 'deal_type';

    public function __construct(
        private readonly DealTypeRepositoryInterface $types,
        private readonly DealRepositoryInterface $deals,
        private readonly AuditServiceInterface $auditService,
    ) {
    }

    public function findAll(bool $onlyActive = false): array
    {
        return $this->types->findAll($onlyActive);
    }

    public function findById(int $id): DealType
    {
        return $this->types->findById($id) ?? throw DealTypeNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): DealType
    {
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            throw DealValidationException::invalid('Deal type name must not be empty.');
        }
        if ($this->types->existsByName($name)) {
            throw DealConflictException::duplicateTypeName($name);
        }

        $type = new DealType(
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

    public function update(int $id, array $data, ?int $actorId = null): DealType
    {
        $type = $this->findById($id);
        $before = $this->snapshot($type);

        if (array_key_exists('name', $data)) {
            $name = trim($data['name']);
            if ($name === '') {
                throw DealValidationException::invalid('Deal type name must not be empty.');
            }
            if ($this->types->existsByName($name, $id)) {
                throw DealConflictException::duplicateTypeName($name);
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

        if ($this->deals->countByType($id) > 0) {
            throw DealConflictException::typeInUse($id);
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
            throw DealValidationException::invalidColor((string) $color);
        }

        return $color;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(DealType $type): array
    {
        return [
            'name' => $type->getName(),
            'color' => $type->getColor(),
            'sortOrder' => $type->getSortOrder(),
            'isActive' => $type->isActive(),
        ];
    }
}
