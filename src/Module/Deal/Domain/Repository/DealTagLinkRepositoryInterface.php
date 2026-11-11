<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

/**
 * Связь many-to-many `deal_tag_links` (без отдельной сущности).
 */
interface DealTagLinkRepositoryInterface
{
    /**
     * @return list<int>
     */
    public function findTagIdsByDeal(int $dealId): array;

    /**
     * Полностью заменяет набор тегов сделки.
     *
     * @param list<int> $tagIds
     */
    public function replaceForDeal(int $dealId, array $tagIds): void;

    public function add(int $dealId, int $tagId): void;

    public function remove(int $dealId, int $tagId): void;

    public function deleteByDeal(int $dealId): void;
}
