<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\EnforcementDocument;
use App\Module\Payroll\Domain\Entity\EnforcementWithholding;
use App\Module\Payroll\Domain\ValueObject\EnforcementCalculationResult;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface EnforcementServiceInterface
{
    /**
     * @return PaginatedResult<EnforcementDocument>
     */
    public function findDocumentPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?string $kind = null,
    ): PaginatedResult;

    public function findDocumentById(int $id): EnforcementDocument;

    /**
     * @param array<array-key, mixed> $data
     */
    public function createDocument(array $data, ?int $actorId = null): EnforcementDocument;

    /**
     * @param array<array-key, mixed> $data
     */
    public function updateDocument(int $id, array $data, ?int $actorId = null): EnforcementDocument;

    public function deleteDocument(int $id, ?int $actorId = null): void;

    /**
     * @return PaginatedResult<EnforcementWithholding>
     */
    public function findWithholdingPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?int $documentId = null,
        ?string $status = null,
        ?string $sourceType = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    public function findWithholdingById(int $id): EnforcementWithholding;

    public function markTransferred(int $id, ?int $actorId = null): EnforcementWithholding;

    public function buildRegister(DateTimeImmutable $from, DateTimeImmutable $to, string $format): string;

    public function previewForEmployee(
        int $employeeId,
        int $baseAmount,
        PayrollPolicyConfig $config,
        DateTimeImmutable $date,
    ): EnforcementCalculationResult;

    public function applyToSource(
        string $sourceType,
        int $sourceId,
        int $employeeId,
        int $baseAmount,
        PayrollPolicyConfig $config,
        DateTimeImmutable $accrualDate,
    ): EnforcementCalculationResult;

    public function cancelSource(string $sourceType, int $sourceId): void;

    public function markSourceTransferred(
        string $sourceType,
        int $sourceId,
        ?DateTimeImmutable $at = null,
    ): void;

    public function deleteSource(string $sourceType, int $sourceId): void;
}
