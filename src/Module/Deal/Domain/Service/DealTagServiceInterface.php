<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\DealTag;

interface DealTagServiceInterface
{
    /**
     * @return list<DealTag>
     */
    public function findAll(bool $onlyActive = false): array;

    public function findById(int $id): DealTag;

    /**
     * @return list<DealTag>
     */
    public function findByDeal(int $dealId): array;

    /**
     * @param array{
     *     name: string,
     *     color?: string|null,
     *     sortOrder?: int,
     *     isActive?: bool
     * } $data
     */
    public function create(array $data, ?int $actorId = null): DealTag;

    /**
     * @param array{name?: string, color?: string|null, sortOrder?: int, isActive?: bool} $data
     */
    public function update(int $id, array $data, ?int $actorId = null): DealTag;

    public function delete(int $id, ?int $actorId = null): void;

    /**
     * @param list<int> $tagIds
     *
     * @return list<DealTag>
     */
    public function reorder(array $tagIds, ?int $actorId = null): array;

    /**
     * @param list<int> $tagIds
     */
    public function syncTags(int $dealId, array $tagIds, ?int $actorId = null): void;
}
