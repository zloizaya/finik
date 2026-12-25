<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\EmployeeHistory;

interface EmployeeHistoryRepositoryInterface
{
    public function findForEmployee(int $employeeId): array;
    public function save(EmployeeHistory $history): void;
    public function deleteAllForEmployee(int $employeeId): void;
}
