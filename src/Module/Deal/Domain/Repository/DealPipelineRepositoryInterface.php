<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

use App\Module\Deal\Domain\Entity\DealPipeline;

interface DealPipelineRepositoryInterface
{
    public function findById(int $id): ?DealPipeline;

    /**
     * @return list<DealPipeline>
     */
    public function findAll(): array;

    /**
     * Воронка по умолчанию; ровно одна — инвариант сервиса.
     */
    public function findDefault(): ?DealPipeline;

    public function existsByName(string $name, ?int $exceptId = null): bool;

    public function maxSortOrder(): int;

    public function save(DealPipeline $pipeline): void;

    public function delete(DealPipeline $pipeline): void;
}
