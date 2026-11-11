<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function usort;
use function max;


final class InMemoryDealTypeRepository implements DealTypeRepositoryInterface
{
    /** @var array<int, DealType> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?DealType
    {
        return $this->items[$id] ?? null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn (DealType $type): bool => !$onlyActive || $type->isActive(),
        ));

        usort(
            $items,
            static fn (DealType $left, DealType $right): int => [$left->getSortOrder(), $left->getId()]
                <=> [$right->getSortOrder(), $right->getId()],
        );

        return $items;
    }

    public function findByName(string $name): ?DealType
    {
        foreach ($this->items as $type) {
            if ($type->getName() === $name) {
                return $type;
            }
        }

        return null;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        foreach ($this->items as $type) {
            if ($type->getName() === $name && $type->getId() !== $exceptId) {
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

    public function save(DealType $type): void
    {
        if ($type->getId() === null) {
            $property = new ReflectionProperty(DealType::class, 'id');
            $property->setValue($type, $this->nextId++);
        }

        $id = $type->getId();
        if ($id !== null) {
            $this->items[$id] = $type;
        }
    }

    public function delete(DealType $type): void
    {
        $id = $type->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
