<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\EnforcementDocument;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface EnforcementDocumentRepositoryInterface
{
    public function findById(int $id): ?EnforcementDocument;

    /**
     * @return PaginatedResult<EnforcementDocument>
     */
    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?string $kind = null,
    ): PaginatedResult;

    /**
     * Действующие документы сотрудника на дату (period_start <= date AND
     * (period_end IS NULL OR period_end >= date)).
     *
     * @return list<EnforcementDocument>
     */
    public function findActiveForEmployee(int $employeeId, DateTimeImmutable $date): array;

    public function save(EnforcementDocument $document): void;

    public function delete(EnforcementDocument $document): void;
}
