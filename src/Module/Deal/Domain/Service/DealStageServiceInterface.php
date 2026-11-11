<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\DealStage;

interface DealStageServiceInterface
{
    /**
     * @return list<DealStage>
     */
    public function findByPipeline(int $pipelineId): array;

    public function findById(int $id): DealStage;

    /**
     * @param array{
     *     pipelineId: int,
     *     name: string,
     *     sortOrder?: int,
     *     color?: string,
     *     group?: \App\Module\Deal\Domain\Enum\DealStageGroup|string
     * } $data
     */
    public function create(array $data, ?int $actorId = null): DealStage;

    /**
     * @param array{
     *     name?: string,
     *     sortOrder?: int,
     *     color?: string,
     *     group?: \App\Module\Deal\Domain\Enum\DealStageGroup|string
     * } $data
     */
    public function update(int $id, array $data, ?int $actorId = null): DealStage;

    public function delete(int $id, ?int $actorId = null): void;

    /**
     * Полный список id воронки в новом порядке.
     *
     * @param list<int> $stageIds
     *
     * @return list<DealStage>
     */
    public function reorder(int $pipelineId, array $stageIds, ?int $actorId = null): array;
}
