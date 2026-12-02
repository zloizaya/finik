<?php

declare(strict_types=1);

namespace App\Tests\Unit\Task\Support;

use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function max;
use function mb_strtolower;
use function trim;
use function usort;

final class InMemoryTaskTypeRepository implements TaskTypeRepositoryInterface
{
    /** @var array<int, TaskType> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?TaskType
    {
        return $this->items[$id] ?? null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn (TaskType $type): bool => !$onlyActive || $type->isActive(),
        ));

        usort(
            $items,
            static fn (TaskType $left, TaskType $right): int => [$left->getSortOrder(), $left->getId()]
                <=> [$right->getSortOrder(), $right->getId()],
        );

        return $items;
    }

    public function findByName(string $name): ?TaskType
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->items as $type) {
            if (mb_strtolower(trim($type->getName())) === $needle) {
                return $type;
            }
        }

        return null;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->items as $type) {
            if ($type->getId() === $exceptId) {
                continue;
            }

            if (mb_strtolower(trim($type->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = 0;
        foreach ($this->items as $type) {
            $max = max($max, $type->getSortOrder());
        }

        return $max;
    }

    public function save(TaskType $type): void
    {
        if ($type->getId() === null) {
            $property = new ReflectionProperty(TaskType::class, 'id');
            $property->setValue($type, $this->nextId++);
        }

        $id = $type->getId();
        if ($id !== null) {
            $this->items[$id] = $type;
        }
    }

    public function delete(TaskType $type): void
    {
        $id = $type->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
