<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Entity\DealCustomField;
use App\Module\Deal\Domain\Repository\DealCustomFieldRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function max;
use function mb_strtolower;
use function trim;
use function usort;

final class InMemoryDealCustomFieldRepository implements DealCustomFieldRepositoryInterface
{
    /** @var array<int, DealCustomField> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?DealCustomField
    {
        return $this->items[$id] ?? null;
    }

    public function findByCode(string $code): ?DealCustomField
    {
        foreach ($this->items as $field) {
            if ($field->getCode() === trim($code)) {
                return $field;
            }
        }

        return null;
    }

    public function findAll(bool $includeArchived = false): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn(DealCustomField $field): bool => $includeArchived || !$field->isArchived(),
        ));

        usort(
            $items,
            static fn(DealCustomField $left, DealCustomField $right): int => [$left->getSortOrder(), $left->getId()]
                <=> [$right->getSortOrder(), $right->getId()],
        );

        return $items;
    }

    public function findByIds(array $ids): array
    {
        $result = [];
        foreach ($this->findAll(true) as $field) {
            if ($field->getId() !== null && in_array($field->getId(), $ids, true)) {
                $result[] = $field;
            }
        }

        return $result;
    }

    public function existsByCode(string $code, ?int $exceptId = null): bool
    {
        foreach ($this->items as $field) {
            if ($field->getCode() === trim($code) && $field->getId() !== $exceptId) {
                return true;
            }
        }

        return false;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->items as $field) {
            if ($field->getId() === $exceptId) {
                continue;
            }
            if (mb_strtolower(trim($field->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = 0;
        foreach ($this->items as $field) {
            $max = max($max, $field->getSortOrder());
        }

        return $max;
    }

    public function save(DealCustomField $field): void
    {
        if ($field->getId() === null) {
            $property = new ReflectionProperty(DealCustomField::class, 'id');
            $property->setValue($field, $this->nextId++);
        }

        $id = $field->getId();
        if ($id !== null) {
            $this->items[$id] = $field;
        }
    }

    public function delete(DealCustomField $field): void
    {
        $id = $field->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
