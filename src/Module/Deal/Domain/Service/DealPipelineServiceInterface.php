<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\DealPipeline;

interface DealPipelineServiceInterface
{
    /**
     * @return list<DealPipeline>
     */
    public function findAll(): array;

    public function findById(int $id): DealPipeline;

    /**
     * @param array{
     *     name: string,
     *     isDefault?: bool,
     *     sortOrder?: int,
     *     autoWonStageId?: int|null,
     *     autoLostStageId?: int|null
     * } $data
     */
    public function create(array $data, ?int $actorId = null): DealPipeline;

    /**
     * @param array{
     *     name?: string,
     *     isDefault?: bool,
     *     sortOrder?: int,
     *     autoWonStageId?: int|null,
     *     autoLostStageId?: int|null
     * } $data
     */
    public function update(int $id, array $data, ?int $actorId = null): DealPipeline;

    public function delete(int $id, ?int $actorId = null): void;
}
