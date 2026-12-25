<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\EnforcementDocument;

/**
 * @implements PresenterInterface<EnforcementDocument>
 */
final readonly class EnforcementDocumentPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof EnforcementDocument) {
            return [];
        }
        $employee = $value->getEmployee();

        return [
            'id' => $value->getId(),
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'kind' => $value->getKind(),
            'kindLabel' => $value->getKindEnum()->label(),
            'recipient' => $value->getRecipient(),
            'basisDocument' => $value->getBasisDocument(),
            'percentBps' => $value->getPercentBps(),
            'fixedAmountKopecks' => $value->getFixedAmountKopecks(),
            'periodStart' => $value->getPeriodStart()->format('Y-m-d'),
            'periodEnd' => $value->getPeriodEnd()?->format('Y-m-d'),
            'maxWithholdingBps' => $value->getMaxWithholdingBps(),
            'priority' => $value->getPriority(),
            'scanAttachmentId' => $value->getScanAttachmentId(),
            'status' => $value->getStatus(),
            'statusLabel' => $value->getStatusEnum()->label(),
            'createdByUserId' => $value->getCreatedByUserId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
