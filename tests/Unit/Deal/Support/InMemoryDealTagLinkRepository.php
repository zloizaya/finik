<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Repository\DealTagLinkRepositoryInterface;

use function array_filter;
use function array_unique;
use function array_values;
use function in_array;
use function sort;


final class InMemoryDealTagLinkRepository implements DealTagLinkRepositoryInterface
{
    /** @var array<int, list<int>> */
    private array $links = [];

    public function findTagIdsByDeal(int $dealId): array
    {
        return $this->links[$dealId] ?? [];
    }

    public function replaceForDeal(int $dealId, array $tagIds): void
    {
        $this->links[$dealId] = array_values(array_unique($tagIds));
        sort($this->links[$dealId]);
    }

    public function add(int $dealId, int $tagId): void
    {
        $ids = $this->links[$dealId] ?? [];
        if (!in_array($tagId, $ids, true)) {
            $ids[] = $tagId;
        }
        sort($ids);
        $this->links[$dealId] = $ids;
    }

    public function remove(int $dealId, int $tagId): void
    {
        $this->links[$dealId] = array_values(array_filter(
            $this->links[$dealId] ?? [],
            static fn (int $id): bool => $id !== $tagId,
        ));
    }

    public function deleteByDeal(int $dealId): void
    {
        unset($this->links[$dealId]);
    }

    public function deleteByTag(int $tagId): void
    {
        foreach ($this->links as $dealId => $tagIds) {
            $this->links[$dealId] = array_values(array_filter(
                $tagIds,
                static fn (int $id): bool => $id !== $tagId,
            ));
        }
    }

    /**
     * @return array<int, list<int>>
     */
    public function all(): array
    {
        return $this->links;
    }
}
