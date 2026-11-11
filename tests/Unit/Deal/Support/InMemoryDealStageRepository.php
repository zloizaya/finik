<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function count;
use function usort;
use function max;


final class InMemoryDealStageRepository implements DealStageRepositoryInterface
{
    /** @var array<int, DealStage> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?DealStage
    {
        return $this->items[$id] ?? null;
    }

    public function findByPipeline(int $pipelineId): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn (DealStage $stage): bool => $stage->getPipelineId() === $pipelineId,
        ));

        usort(
            $items,
            static fn (DealStage $left, DealStage $right): int => [$left->getSortOrder(), $left->getId()]
                <=> [$right->getSortOrder(), $right->getId()],
        );

        return $items;
    }

    public function findByPipelineAndGroup(int $pipelineId, DealStageGroup $group): array
    {
        return array_values(array_filter(
            $this->findByPipeline($pipelineId),
            static fn (DealStage $stage): bool => $stage->getGroup() === $group,
        ));
    }

    public function findAll(): array
    {
        $items = array_values($this->items);
        usort(
            $items,
            static fn (DealStage $left, DealStage $right): int => [
                $left->getPipelineId(),
                $left->getSortOrder(),
                $left->getId(),
            ] <=> [
                $right->getPipelineId(),
                $right->getSortOrder(),
                $right->getId(),
            ],
        );

        return $items;
    }

    public function existsByName(int $pipelineId, string $name, ?int $exceptId = null): bool
    {
        foreach ($this->items as $stage) {
            if ($stage->getPipelineId() === $pipelineId && $stage->getName() === $name && $stage->getId() !== $exceptId) {
                return true;
            }
        }

        return false;
    }

    public function countByPipeline(int $pipelineId): int
    {
        return count(array_filter(
            $this->items,
            static fn (DealStage $stage): bool => $stage->getPipelineId() === $pipelineId,
        ));
    }

    public function maxSortOrder(int $pipelineId): int
    {
        $max = 0;
        foreach ($this->findByPipeline($pipelineId) as $stage) {
            $max = max($max, $stage->getSortOrder());
        }

        return $max;
    }

    public function save(DealStage $stage): void
    {
        if ($stage->getId() === null) {
            $property = new ReflectionProperty(DealStage::class, 'id');
            $property->setValue($stage, $this->nextId++);
        }

        $id = $stage->getId();
        if ($id !== null) {
            $this->items[$id] = $stage;
        }
    }

    public function delete(DealStage $stage): void
    {
        $id = $stage->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
