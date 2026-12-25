<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface SeveranceServiceInterface
{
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

    public function findById(int $id): SeveranceCalculation;

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>
     */
    public function preview(array $data): array;

    /**
     * @param array<array-key, mixed> $data
     */
    public function create(array $data, ?int $actorId = null): SeveranceCalculation;

    /**
     * @param array<array-key, mixed> $data
     */
    public function update(int $id, array $data): SeveranceCalculation;

    public function approve(int $id, ?int $actorId = null): SeveranceCalculation;

    public function pay(
        int $id,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $actorId = null,
        ?int $amount = null,

    ): SeveranceCalculation;

    public function cancel(int $id, ?int $actorId = null): SeveranceCalculation;

    public function delete(int $id, ?int $actorId = null): void;
}
