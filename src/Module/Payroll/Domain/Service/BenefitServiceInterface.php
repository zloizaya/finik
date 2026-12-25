<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface BenefitServiceInterface
{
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

    public function findById(int $id): EmployeeBenefit;

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>
     */
    public function preview(array $data): array;

    /**
     * @param array<array-key, mixed> $data
     */
    public function create(array $data, ?int $actorId = null): EmployeeBenefit;

    /**
     * @param array<array-key, mixed> $data
     */
    public function update(int $id, array $data): EmployeeBenefit;

    public function approve(int $id, ?int $actorId = null): EmployeeBenefit;

    public function pay(
        int $id,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $actorId = null,
        ?int $amount = null,

    ): EmployeeBenefit;

    public function cancel(int $id, ?int $actorId = null): EmployeeBenefit;

    public function delete(int $id, ?int $actorId = null): void;
}
