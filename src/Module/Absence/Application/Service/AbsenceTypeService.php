<?php

declare(strict_types=1);

namespace App\Module\Absence\Application\Service;

use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Absence\Domain\Exception\AbsenceTypeConflictException;
use App\Module\Absence\Domain\Exception\AbsenceTypeInUseException;
use App\Module\Absence\Domain\Exception\AbsenceTypeNotFoundException;
use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Absence\Domain\Service\AbsenceTypeServiceInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use InvalidArgumentException;

use function array_key_exists;
use function is_string;
use function mb_strtolower;
use function trim;

final readonly class AbsenceTypeService implements AbsenceTypeServiceInterface
{
    private const ENTITY_TYPE = 'absence_type';

    public function __construct(
        private AbsenceTypeRepositoryInterface $types,
        private AbsenceRepositoryInterface $absences,
        private AuditServiceInterface $audit,
    ) {}

    public function findAll(bool $onlyActive = false): array
    {
        return $this->types->findAll($onlyActive);
    }

    public function findById(int $id): AbsenceType
    {
        return $this->types->findById($id) ?? throw AbsenceTypeNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): AbsenceType
    {
        $name = $this->name($data['name'] ?? '');
        $code = $this->code($data['code'] ?? '');
        if ($this->types->existsByCode($code)) {
            throw AbsenceTypeConflictException::duplicateCode($code);
        }

        $type = new AbsenceType(
            $name,
            $code,
            $this->color($data['color'] ?? null),
            array_key_exists('sortOrder', $data)
                ? $data['sortOrder']
                : $this->types->maxSortOrder() + 10,
            array_key_exists('isActive', $data) ? $data['isActive'] : true,
        );
        $this->types->save($type);
        $this->audit->log(self::ENTITY_TYPE, (string) $type->getId(), AuditAction::Create, $actorId);

        return $type;
    }

    public function update(int $id, array $data, ?int $actorId = null): AbsenceType
    {
        $type = $this->findById($id);
        $before = $this->snapshot($type);

        if (array_key_exists('name', $data)) {
            $type->changeName($this->name($data['name']));
        }
        if (array_key_exists('code', $data)) {
            $code = $this->code($data['code']);
            if ($this->types->existsByCode($code, $id)) {
                throw AbsenceTypeConflictException::duplicateCode($code);
            }
            $type->changeCode($code);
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
        $changes = $this->audit->diff($before, $this->snapshot($type));
        if ($changes !== []) {
            $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        return $type;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $type = $this->findById($id);
        $usageCount = $this->absences->countByType($id);
        if ($usageCount > 0) {
            throw AbsenceTypeInUseException::forType($id, $usageCount);
        }

        $this->types->delete($type);
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    public function reorder(array $items, ?int $actorId = null): array
    {
        if ($items === []) {
            throw new InvalidArgumentException('Reorder payload must not be empty.');
        }

        $result = [];
        $position = 0;
        foreach ($items as $item) {
            $id = $item['id'];
            $type = $this->findById($id);

            if (array_key_exists('sortOrder', $item)) {
                $position = $item['sortOrder'];
            } else {
                $position += 10;
            }

            $type->changeSortOrder($position);
            $this->types->save($type);
            $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, [
                'sortOrder' => $position,
            ]);
            $result[] = $type;
        }

        return $result;
    }

    private function name(mixed $value): string
    {
        $name = is_string($value) ? trim($value) : '';
        if ($name === '') {
            throw new InvalidArgumentException('Absence type name must not be empty.');
        }

        return $name;
    }

    private function code(mixed $value): string
    {
        $code = is_string($value) ? mb_strtolower(trim($value)) : '';
        if ($code === '') {
            throw new InvalidArgumentException('Absence type code must not be empty.');
        }

        return $code;
    }

    private function color(mixed $value): string
    {
        if ($value === null || $value === '') {
            return AbsenceType::DEFAULT_COLOR;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException('Absence type color must be a string.');
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(AbsenceType $type): array
    {
        return [
            'name' => $type->getName(),
            'code' => $type->getCode(),
            'color' => $type->getColor(),
            'sortOrder' => $type->getSortOrder(),
            'isActive' => $type->isActive(),
        ];
    }
}
