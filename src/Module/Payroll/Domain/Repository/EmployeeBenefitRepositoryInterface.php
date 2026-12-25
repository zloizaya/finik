<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface EmployeeBenefitRepositoryInterface
{
    public function findById(int $id): ?EmployeeBenefit;

    /**
     * @return list<EmployeeBenefit>
     */
    public function findAll(): array;

    /**
     * @return PaginatedResult<EmployeeBenefit>
     */
    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $kind = null,
        ?string $status = null,
        ?string $mode = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    public function save(EmployeeBenefit $benefit): void;

    public function delete(EmployeeBenefit $benefit): void;

    /** @return list<EmployeeBenefit> */
    public function findByEmployeeForUpdate(int $employeeId): array;
}
