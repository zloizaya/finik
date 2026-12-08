<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Service;

use App\Module\Absence\Domain\Entity\AbsenceType;

interface AbsenceTypeServiceInterface
{
    /**
     * @return list<AbsenceType>
     */
    public function findAll(bool $onlyActive = false): array;

    public function findById(int $id): AbsenceType;

    /**
     * @param array{name: string, code: string, color?: string|null, sortOrder?: int, isActive?: bool} $data
     */
    public function create(array $data, ?int $actorId = null): AbsenceType;

    /**
     * @param array{name?: string, code?: string, color?: string|null, sortOrder?: int, isActive?: bool} $data
     */
    public function update(int $id, array $data, ?int $actorId = null): AbsenceType;

    public function delete(int $id, ?int $actorId = null): void;

    /**
     * Порядок типов: список id (порядок массива) или пары `{id, sortOrder}`.
     *
     * @param list<array{id: int, sortOrder?: int}> $items
     * @return list<AbsenceType>
     */
    public function reorder(array $items, ?int $actorId = null): array;
}
