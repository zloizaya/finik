<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\EnforcementWithholding;

/**
 * @implements PresenterInterface<EnforcementWithholding>
 */
final readonly class EnforcementWithholdingPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof EnforcementWithholding) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'documentId' => $value->getDocumentId(),
            'employeeId' => $value->getEmployeeId(),
            'sourceType' => $value->getSourceType(),
            'sourceId' => $value->getSourceId(),
            'accrualDate' => $value->getAccrualDate()->format('Y-m-d'),
            'baseAmountKopecks' => $value->getBaseAmount(),
            'baseAmount' => $value->getBaseAmount(),
            'claimedAmountKopecks' => $value->getClaimedAmount(),
            'claimedAmount' => $value->getClaimedAmount(),
            'withheldAmountKopecks' => $value->getWithheldAmount(),
            'withheldAmount' => $value->getWithheldAmount(),
            'transferredAmountKopecks' => $value->getTransferredAmount(),
            'transferredAmount' => $value->getTransferredAmount(),
            'arrearsBeforeKopecks' => $value->getArrearsBefore(),
            'arrearsAfterKopecks' => $value->getArrearsAfter(),
            'priority' => $value->getPriority(),
            'status' => $value->getStatus(),
            'statusLabel' => $value->getStatusEnum()->label(),
            'transferredAt' => $value->getTransferredAt()?->format(DATE_ATOM),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
