<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface VacationCalculationRepositoryInterface
{
    public function findById(int $id): ?VacationCalculation;

    /**
     * @return list<VacationCalculation>
     */
    public function findAll(): array;

    /**
     * @return PaginatedResult<VacationCalculation>
     */
    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    /**
     * Все неотменённые отпуска сотрудника, пересекающие период.
     *
     * @return list<VacationCalculation>
     */
    public function findOverlapping(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $excludeId = null,
        ?bool $activeOnly = null,
    ): array;

    /**
     * Утверждённые/выплаченные отпуска, пересекающие период (для вычета дней
     * из оклада и расчёта компенсации).
     *
     * @return list<VacationCalculation>
     */
    public function findApprovedOverlapping(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $excludeId = null,
    ): array;

    /**
     * Утверждённые/выплаченные отпуска сотрудника за календарный год.
     *
     * @return list<VacationCalculation>
     */
    public function findApprovedForYear(int $employeeId, int $year, ?int $excludeId = null): array;

    public function save(VacationCalculation $calculation): void;

    public function delete(VacationCalculation $calculation): void;

    /** @return list<VacationCalculation> */
    public function findByEmployeeForUpdate(int $employeeId): array;
}
