<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface SeveranceCalculationRepositoryInterface
{
    public function findById(int $id): ?SeveranceCalculation;

    /**
     * @return list<SeveranceCalculation>
     */
    public function findAll(): array;

    /**
     * @return PaginatedResult<SeveranceCalculation>
     */
    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    public function save(SeveranceCalculation $calculation): void;

    public function delete(SeveranceCalculation $calculation): void;

    /** @return list<SeveranceCalculation> */
    public function findByEmployeeForUpdate(int $employeeId): array;
}
