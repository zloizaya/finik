<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\StaffUnit;
use DateTimeImmutable;

interface StaffUnitRepositoryInterface
{
    public function findById(int $id): ?StaffUnit;

    /** @return list<StaffUnit> */
    public function findAll(?int $positionId = null, ?int $employeeId = null, bool $activeOnly = false): array;

    public function findActiveByEmployee(int $employeeId, ?int $exceptId = null): ?StaffUnit;

    public function countByPosition(int $positionId): int;

    public function save(StaffUnit $unit): void;

    public function delete(StaffUnit $unit): void;
}
