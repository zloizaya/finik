<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use ReflectionProperty;

use function array_values;
use function usort;

final class InMemoryDealPipelineRepository implements DealPipelineRepositoryInterface
{
    /** @var array<int, DealPipeline> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?DealPipeline
    {
        return $this->items[$id] ?? null;
    }

    public function findAll(): array
    {
        $items = array_values($this->items);
        usort(
            $items,
            static fn (DealPipeline $left, DealPipeline $right): int => [$left->getSortOrder(), $left->getId()]
                <=> [$right->getSortOrder(), $right->getId()],
        );

        return $items;
    }

    public function findDefault(): ?DealPipeline
    {
        foreach ($this->items as $pipeline) {
            if ($pipeline->isDefault()) {
                return $pipeline;
            }
        }

        return null;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        foreach ($this->items as $pipeline) {
            if ($pipeline->getName() === $name && $pipeline->getId() !== $exceptId) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = 0;
        foreach ($this->items as $pipeline) {
            $max = max($max, $pipeline->getSortOrder());
        }

        return $max;
    }

    public function save(DealPipeline $pipeline): void
    {
        if ($pipeline->getId() === null) {
            $property = new ReflectionProperty(DealPipeline::class, 'id');
            $property->setValue($pipeline, $this->nextId++);
        }

        $id = $pipeline->getId();
        if ($id !== null) {
            $this->items[$id] = $pipeline;
        }
    }

    public function delete(DealPipeline $pipeline): void
    {
        $id = $pipeline->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
