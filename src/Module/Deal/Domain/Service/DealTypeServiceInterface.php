<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\DealType;

interface DealTypeServiceInterface
{
    /**
     * @return list<DealType>
     */
    public function findAll(bool $onlyActive = false): array;

    public function findById(int $id): DealType;

    /**
     * @param array{
     *     name: string,
     *     color?: string|null,
     *     sortOrder?: int,
     *     isActive?: bool
     * } $data
     */
    public function create(array $data, ?int $actorId = null): DealType;

    /**
     * @param array{name?: string, color?: string|null, sortOrder?: int, isActive?: bool} $data
     */
    public function update(int $id, array $data, ?int $actorId = null): DealType;

    public function delete(int $id, ?int $actorId = null): void;
}
