<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

use App\Module\Deal\Domain\Entity\DealTag;

interface DealTagRepositoryInterface
{
    public function findById(int $id): ?DealTag;

    /**
     * @return list<DealTag>
     */
    public function findAll(bool $onlyActive = false): array;

    public function findByName(string $name): ?DealTag;

    public function existsByName(string $name, ?int $exceptId = null): bool;

    public function maxSortOrder(): int;

    /**
     * Теги сделки в порядке `sort_order, id`.
     *
     * @return list<DealTag>
     */
    public function findTagsByDeal(int $dealId): array;

    /**
     * @return list<int>
     */
    public function findTagIdsByDeal(int $dealId): array;

    /**
     * Полностью заменяет набор тегов сделки.
     *
     * @param list<int> $tagIds
     */
    public function syncTags(int $dealId, array $tagIds): void;

    /**
     * Количество сделок по каждому тегу.
     *
     * @param list<int> $tagIds
     *
     * @return array<int, int>
     */
    public function countUsageByTagIds(array $tagIds): array;

    public function save(DealTag $tag): void;

    public function delete(DealTag $tag): void;
}
