<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\VacationCalculation;

/**
 * @implements PresenterInterface<VacationCalculation>
 */
final readonly class VacationPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof VacationCalculation) {
            return [];
        }
        $employee = $value->getEmployee();

        return [
            'id' => $value->getId(),
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'hrOrderId' => $value->getHrOrderId(),
            'absenceId' => $value->getAbsenceId(),
            'policyId' => $value->getPolicyId(),
            'startDate' => $value->getStartDate()->format('Y-m-d'),
            'endDate' => $value->getEndDate()->format('Y-m-d'),
            'days' => $value->getDays(),
            'status' => $value->getStatus(),
            'statusLabel' => $value->getStatusEnum()->label(),
            'manualEarningsKopecks' => $value->getManualEarningsKopecks(),
            'manualAverageEarningsKopecks' => $value->getManualEarningsKopecks(),
            'manualAverageDailyKopecks' => $value->getManualAverageDailyKopecks(),
            'averageEarningsKopecks' => $value->getAverageEarningsKopecks(),
            'averageDailyKopecks' => $value->getAverageDailyKopecks(),
            'grossAmount' => $value->getGrossAmount(),
            'vacationPayKopecks' => $value->getGrossAmount(),
            'ndfl' => $value->getNdfl(),
            'contributions' => $value->getContributions(),
            'netAmount' => $value->getNetAmount(),
            'deductionAmount' => $value->getDeductionAmount(),
            'payableAmount' => $value->getPayableAmount(),
            'currency' => $employee->getCurrency(),
            'breakdown' => $value->getBreakdown(),
            'warnings' => $value->getWarnings(),
            'paidAt' => $value->getPaidAt()?->format('Y-m-d'),
            'walletId' => $value->getWalletId(),
            'transactionId' => $value->getTransactionId(),
            'createdByUserId' => $value->getCreatedByUserId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
