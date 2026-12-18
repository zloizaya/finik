<?php

declare(strict_types=1);

namespace App\Tests\Unit\Task\Support;

use App\Module\Task\Domain\Entity\TaskWorkspace;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use ReflectionProperty;

use function array_values;
use function max;
use function mb_strtolower;
use function trim;
use function usort;

final class InMemoryTaskWorkspaceRepository implements TaskWorkspaceRepositoryInterface
{
    /** @var array<int, TaskWorkspace> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?TaskWorkspace
    {
        return $this->items[$id] ?? null;
    }

    public function findAll(): array
    {
        $items = array_values($this->items);
        usort(
            $items,
            static fn (TaskWorkspace $left, TaskWorkspace $right): int => [$left->getSortOrder(), $left->getId()]
                <=> [$right->getSortOrder(), $right->getId()],
        );

        return $items;
    }

    public function findDefault(): ?TaskWorkspace
    {
        foreach ($this->findAll() as $workspace) {
            if ($workspace->isDefault()) {
                return $workspace;
            }
        }

        return null;
    }

    public function findByName(string $name): ?TaskWorkspace
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->findAll() as $workspace) {
            if (mb_strtolower(trim($workspace->getName())) === $needle) {
                return $workspace;
            }
        }

        return null;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->findAll() as $workspace) {
            if ($exceptId !== null && $workspace->getId() === $exceptId) {
                continue;
            }
            if (mb_strtolower(trim($workspace->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = 0;
        foreach ($this->items as $workspace) {
            $max = max($max, $workspace->getSortOrder());
        }

        return $max;
    }

    public function save(TaskWorkspace $workspace): void
    {
        if ($workspace->getId() === null) {
            $property = new ReflectionProperty(TaskWorkspace::class, 'id');
            $property->setValue($workspace, $this->nextId++);
        }

        $id = $workspace->getId();
        if ($id !== null) {
            $this->items[$id] = $workspace;
        }
    }

    public function delete(TaskWorkspace $workspace): void
    {
        $id = $workspace->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
