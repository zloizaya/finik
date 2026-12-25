<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\PayrollReportExport;

/**
 * @implements PresenterInterface<PayrollReportExport>
 */
final readonly class PayrollReportExportPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof PayrollReportExport) {
            return [];
        }
        $params = $value->getParams();
        $warnings = is_array($params) && is_array($params['warnings'] ?? null) ? $params['warnings'] : [];

        return [
            'id' => $value->getId(),
            'reportType' => $value->getReportType(),
            'year' => $value->getYear(),
            'quarter' => $value->getQuarter(),
            'employeeId' => $value->getEmployeeId(),
            'params' => $params,
            'warnings' => $warnings,
            'attachmentId' => $value->getAttachmentId(),
            'fileName' => $value->getFileName(),
            'mimeType' => $value->getMimeType(),
            'size' => $value->getSize(),
            'downloadUrl' => '/payroll/tax-reports/exports/' . ($value->getId() ?? 0) . '/download',
            'createdByUserId' => $value->getCreatedByUserId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
