<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Entity\PayrollReportExport;
use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface NdflReportServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function preview6Ndfl(int $year, int $quarter): array;

    /**
     * @return array<string, mixed>
     */
    public function list2Ndfl(int $year, ?int $employeeId = null): array;

    public function create6NdflExport(int $year, int $quarter, ?int $actorId = null): PayrollReportExport;

    public function create2NdflExport(int $year, ?int $employeeId = null, ?int $actorId = null): PayrollReportExport;

    /**
     * @return PaginatedResult<PayrollReportExport>
     */
    public function findExportPage(
        PaginationParams $params,
        ?string $reportType = null,
        ?int $year = null,
    ): PaginatedResult;

    public function findExportById(int $id): PayrollReportExport;

    /**
     * @return array{contents: string, fileName: string, mimeType: string}
     */
    public function downloadExport(int $id): array;

    public function syncAll(): void;

    public function syncPayrollPayment(PayrollPayment $payment): void;

    public function syncVacation(VacationCalculation $vacation): void;

    public function syncBenefit(EmployeeBenefit $benefit): void;

    public function syncSeverance(SeveranceCalculation $severance): void;

    public function deleteSource(string $sourceType, int $sourceId): void;
}
