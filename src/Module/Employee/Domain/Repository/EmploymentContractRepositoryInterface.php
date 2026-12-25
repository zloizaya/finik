<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\EmploymentContract;
use DateTimeImmutable;

interface EmploymentContractRepositoryInterface
{
    public function findById(int $id): ?EmploymentContract;
    /** @return list<EmploymentContract> */
    public function findForEmployee(int $employeeId): array;
    public function findForEmployeeAndId(int $employeeId, int $id): ?EmploymentContract;
    public function findActiveMain(int $employeeId, ?int $exceptId = null): ?EmploymentContract;

    /**
     * Активные договоры с датой окончания в диапазоне включительно.
     *
     * @return list<EmploymentContract>
     */
    public function findActiveEndingBetween(DateTimeImmutable $from, DateTimeImmutable $to): array;

    public function save(EmploymentContract $contract): void;
    public function delete(EmploymentContract $contract): void;
    public function deleteAllForEmployee(int $employeeId): void;
}
