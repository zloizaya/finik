<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;

interface DealStageRepositoryInterface
{
    public function findById(int $id): ?DealStage;

    /**
     * Стадии воронки в порядке `sort_order, id`.
     *
     * @return list<DealStage>
     */
    public function findByPipeline(int $pipelineId): array;

    /**
     * @return list<DealStage>
     */
    public function findByPipelineAndGroup(int $pipelineId, DealStageGroup $group): array;

    /**
     * @return list<DealStage>
     */
    public function findAll(): array;

    public function existsByName(int $pipelineId, string $name, ?int $exceptId = null): bool;

    public function countByPipeline(int $pipelineId): int;

    public function maxSortOrder(int $pipelineId): int;

    public function save(DealStage $stage): void;

    public function delete(DealStage $stage): void;
}
