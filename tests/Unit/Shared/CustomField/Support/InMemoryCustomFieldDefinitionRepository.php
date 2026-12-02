<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\CustomField\Support;

use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Repository\CustomFieldDefinitionRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function in_array;
use function max;
use function mb_strtolower;
use function trim;
use function usort;

final class InMemoryCustomFieldDefinitionRepository implements CustomFieldDefinitionRepositoryInterface
{
    /** @var array<int, CustomFieldDefinition> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?CustomFieldDefinition
    {
        return $this->items[$id] ?? null;
    }

    public function findByCode(CustomFieldEntityType $entityType, string $code): ?CustomFieldDefinition
    {
        foreach ($this->items as $field) {
            if ($field->getEntityType() === $entityType && $field->getCode() === trim($code)) {
                return $field;
            }
        }

        return null;
    }

    public function findAll(CustomFieldEntityType $entityType, bool $includeArchived = false): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn(CustomFieldDefinition $field): bool => $field->getEntityType() === $entityType
                && ($includeArchived || !$field->isArchived()),
        ));

        usort(
            $items,
            static fn(CustomFieldDefinition $left, CustomFieldDefinition $right): int => [
                $left->getSortOrder(),
                $left->getId(),
            ] <=> [
                $right->getSortOrder(),
                $right->getId(),
            ],
        );

        return $items;
    }

    public function findByIds(CustomFieldEntityType $entityType, array $ids): array
    {
        $result = [];
        foreach ($this->findAll($entityType, true) as $field) {
            if ($field->getId() !== null && in_array($field->getId(), $ids, true)) {
                $result[] = $field;
            }
        }

        return $result;
    }

    public function existsByCode(CustomFieldEntityType $entityType, string $code, ?int $exceptId = null): bool
    {
        foreach ($this->items as $field) {
            if (
                $field->getEntityType() === $entityType
                && $field->getCode() === trim($code)
                && $field->getId() !== $exceptId
            ) {
                return true;
            }
        }

        return false;
    }

    public function existsByName(CustomFieldEntityType $entityType, string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->items as $field) {
            if ($field->getEntityType() !== $entityType || $field->getId() === $exceptId) {
                continue;
            }
            if (mb_strtolower(trim($field->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(CustomFieldEntityType $entityType): int
    {
        $max = 0;
        foreach ($this->items as $field) {
            if ($field->getEntityType() === $entityType) {
                $max = max($max, $field->getSortOrder());
            }
        }

        return $max;
    }

    public function save(CustomFieldDefinition $field): void
    {
        if ($field->getId() === null) {
            $property = new ReflectionProperty(CustomFieldDefinition::class, 'id');
            $property->setValue($field, $this->nextId++);
        }

        $id = $field->getId();
        if ($id !== null) {
            $this->items[$id] = $field;
        }
    }

    public function delete(CustomFieldDefinition $field): void
    {
        $id = $field->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
