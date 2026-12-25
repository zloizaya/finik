<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface VacationServiceInterface
{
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

    public function findById(int $id): VacationCalculation;

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>
     */
    public function preview(array $data): array;

    /**
     * @param array<array-key, mixed> $data
     */
    public function create(array $data, ?int $actorId = null): VacationCalculation;

    /**
     * @param array<array-key, mixed> $data
     */
    public function update(int $id, array $data): VacationCalculation;

    public function approve(int $id, ?int $actorId = null): VacationCalculation;

    public function pay(
        int $id,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $actorId = null,
        ?int $amount = null,

    ): VacationCalculation;

    public function cancel(int $id, ?int $actorId = null): VacationCalculation;

    public function delete(int $id, ?int $actorId = null): void;
}
