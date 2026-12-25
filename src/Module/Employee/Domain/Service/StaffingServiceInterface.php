<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Service;

interface StaffingServiceInterface
{
    /** @return list<array<string, mixed>> */
    public function findPositions(bool $activeOnly = false, ?int $departmentId = null): array;

    /** @return array<string, mixed> */
    public function findPosition(int $id): array;

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function createPosition(array $data, ?int $actorId = null): array;

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function updatePosition(int $id, array $data, ?int $actorId = null): array;

    public function deletePosition(int $id, ?int $actorId = null): void;

    /** @return list<array<string, mixed>> */
    public function findUnits(?int $positionId = null, ?int $employeeId = null, bool $activeOnly = false): array;

    /** @return array<string, mixed> */
    public function findUnit(int $id): array;

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function createUnit(array $data, ?int $actorId = null): array;

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function updateUnit(int $id, array $data, ?int $actorId = null): array;

    public function deleteUnit(int $id, ?int $actorId = null): void;

    /** @return array<string, mixed> */
    public function releaseUnit(int $id, ?string $endDate, ?int $actorId = null): array;

    /** @return array<string, mixed> */
    public function coverage(?int $departmentId = null): array;
}
