<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\EmploymentContract;

interface EmploymentContractRepositoryInterface
{
    public function findById(int $id): ?EmploymentContract;
    public function findForEmployee(int $employeeId): array;
    public function findForEmployeeAndId(int $employeeId, int $id): ?EmploymentContract;
    public function findActiveMain(int $employeeId, ?int $exceptId = null): ?EmploymentContract;
    public function save(EmploymentContract $contract): void;
    public function delete(EmploymentContract $contract): void;
    public function deleteAllForEmployee(int $employeeId): void;
}
