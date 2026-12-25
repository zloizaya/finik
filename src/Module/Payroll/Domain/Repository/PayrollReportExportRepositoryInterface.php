<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\PayrollReportExport;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface PayrollReportExportRepositoryInterface
{
    public function findById(int $id): ?PayrollReportExport;

    /**
     * @return PaginatedResult<PayrollReportExport>
     */
    public function findPage(
        PaginationParams $params,
        ?string $reportType = null,
        ?int $year = null,
    ): PaginatedResult;

    public function save(PayrollReportExport $export): void;

    public function delete(PayrollReportExport $export): void;
}
