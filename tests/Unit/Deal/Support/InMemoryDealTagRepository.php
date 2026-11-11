<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function usort;
use function max;


final class InMemoryDealTagRepository implements DealTagRepositoryInterface
{
    /** @var array<int, DealTag> */
    public array $items = [];

    private int $nextId = 1;

    public function __construct(private readonly InMemoryDealTagLinkRepository $tagLinks)
    {
    }

    public function findById(int $id): ?DealTag
    {
        return $this->items[$id] ?? null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn (DealTag $tag): bool => !$onlyActive || $tag->isActive(),
        ));

        usort(
            $items,
            static fn (DealTag $left, DealTag $right): int => [$left->getSortOrder(), $left->getId()]
                <=> [$right->getSortOrder(), $right->getId()],
        );

        return $items;
    }

    public function findByName(string $name): ?DealTag
    {
        foreach ($this->items as $tag) {
            if ($tag->getName() === $name) {
                return $tag;
            }
        }

        return null;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        foreach ($this->items as $tag) {
            if ($tag->getName() === $name && $tag->getId() !== $exceptId) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = 0;
        foreach ($this->items as $tag) {
            $max = max($max, $tag->getSortOrder());
        }

        return $max;
    }

    public function findTagsByDeal(int $dealId): array
    {
        $tags = [];
        foreach ($this->findTagIdsByDeal($dealId) as $tagId) {
            $tag = $this->items[$tagId] ?? null;
            if ($tag !== null) {
                $tags[] = $tag;
            }
        }

        usort(
            $tags,
            static fn (DealTag $left, DealTag $right): int => [$left->getSortOrder(), $left->getId()]
                <=> [$right->getSortOrder(), $right->getId()],
        );

        return $tags;
    }

    public function findTagIdsByDeal(int $dealId): array
    {
        return $this->tagLinks->findTagIdsByDeal($dealId);
    }

    public function syncTags(int $dealId, array $tagIds): void
    {
        $this->tagLinks->replaceForDeal($dealId, $tagIds);
    }

    public function countUsageByTagIds(array $tagIds): array
    {
        $counts = [];
        foreach ($tagIds as $tagId) {
            $counts[$tagId] = 0;
        }
        foreach ($this->tagLinks->all() as $dealTags) {
            foreach ($dealTags as $tagId) {
                if (isset($counts[$tagId])) {
                    $counts[$tagId]++;
                }
            }
        }

        return $counts;
    }

    public function save(DealTag $tag): void
    {
        if ($tag->getId() === null) {
            $property = new ReflectionProperty(DealTag::class, 'id');
            $property->setValue($tag, $this->nextId++);
        }

        $id = $tag->getId();
        if ($id !== null) {
            $this->items[$id] = $tag;
        }
    }

    public function delete(DealTag $tag): void
    {
        $id = $tag->getId();
        if ($id !== null) {
            unset($this->items[$id]);
            $this->tagLinks->deleteByTag($id);
        }
    }
}
