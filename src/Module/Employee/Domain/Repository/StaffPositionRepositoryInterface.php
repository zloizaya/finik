<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\StaffPosition;

interface StaffPositionRepositoryInterface
{
    public function findById(int $id): ?StaffPosition;

    public function findByCode(string $code): ?StaffPosition;

    /** @return list<StaffPosition> */
    public function findAll(bool $activeOnly = false, ?int $departmentId = null): array;

    public function save(StaffPosition $position): void;

    public function delete(StaffPosition $position): void;
}
