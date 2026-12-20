<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\EnforcementWithholding;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface EnforcementWithholdingRepositoryInterface
{
    public function findById(int $id): ?EnforcementWithholding;

    /**
     * @return PaginatedResult<EnforcementWithholding>
     */
    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?int $documentId = null,
        ?string $status = null,
        ?string $sourceType = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    /**
     * @return list<EnforcementWithholding>
     */
    public function findBySource(string $sourceType, int $sourceId): array;

    /**
     * Последняя неотменённая запись по документу (для переноса остатка долга).
     */
    public function findLatestActiveForDocument(int $documentId): ?EnforcementWithholding;

    /**
     * Записи за период (реестр удержаний).
     *
     * @return list<EnforcementWithholding>
     */
    public function findForRegister(DateTimeImmutable $from, DateTimeImmutable $to): array;

    public function save(EnforcementWithholding $withholding): void;

    public function delete(EnforcementWithholding $withholding): void;

    public function deleteBySource(string $sourceType, int $sourceId): void;
}
