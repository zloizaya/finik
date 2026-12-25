<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Presenter;

use App\Module\Payroll\Domain\Enum\PayrollPayoutSourceType;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\SeveranceCalculation;

/**
 * @implements PresenterInterface<SeveranceCalculation>
 */
final readonly class SeverancePresenter implements PresenterInterface
{
    public function __construct(
        private PayrollPayoutRepositoryInterface $payoutRepository,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof SeveranceCalculation) {
            return [];
        }
        $employee = $value->getEmployee();
        $breakdown = $value->getBreakdown();

        return [
            'id' => $value->getId(),
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'terminationHrOrderId' => $value->getTerminationHrOrderId(),
            'contractId' => $value->getContractId(),
            'terminationDate' => $value->getTerminationDate()->format('Y-m-d'),
            'severanceDays' => $value->getSeveranceDays(),
            'severanceMultiplierBps' => $value->getSeveranceMultiplierBps(),
            'unusedVacationDays' => $value->getUnusedVacationDays(),
            'status' => $value->getStatus(),
            'statusLabel' => $value->getStatusEnum()->label(),
            'policyId' => $value->getPolicyId(),
            'averageEarningsKopecks' => $value->getAverageEarningsKopecks(),
            'averageDailyKopecks' => $value->getAverageDailyKopecks(),
            'severanceAmountKopecks' => $value->getSeveranceAmount(),
            'vacationCompensationKopecks' => $value->getVacationCompensationAmount(),
            'exemptAmountKopecks' => $value->getExemptAmount(),
            'taxableAmountKopecks' => $value->getTaxableAmount(),
            'grossAmount' => $value->getGrossAmount(),
            'ndfl' => $value->getNdfl(),
            'contributions' => $value->getContributions(),
            'netAmount' => $value->getNetAmount(),
            'deductionAmount' => $value->getDeductionAmount(),
            'payableAmount' => $value->getPayableAmount(),
            'paidAmount' => $value->getPaidAmount(),
            'remainingAmount' => $value->getRemainingAmount(),
            'payouts' => $this->presentPayouts(PayrollPayoutSourceType::SEVERANCE->value, (int) $value->getId()),
            'currency' => $employee->getCurrency(),
            'breakdown' => $breakdown,
            'warnings' => $value->getWarnings(),
            'paidAt' => $value->getPaidAt()?->format('Y-m-d'),
            'walletId' => $value->getWalletId(),
            'transactionId' => $value->getTransactionId(),
            'createdByUserId' => $value->getCreatedByUserId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * @return list<array{id: int|null, amount: int, paidAt: string, walletId: int|null, transactionId: int|null, createdAt: string}>
     */
    private function presentPayouts(string $sourceType, int $sourceId): array
    {
        $rows = [];
        foreach ($this->payoutRepository->findBySource($sourceType, $sourceId) as $payout) {
            $rows[] = [
                'id' => $payout->getId(),
                'amount' => $payout->getAmount(),
                'paidAt' => $payout->getPaidAt()->format('Y-m-d'),
                'walletId' => $payout->getWalletId(),
                'transactionId' => $payout->getTransactionId(),
                'createdAt' => $payout->getCreatedAt()->format(DATE_ATOM),
            ];
        }

        return $rows;
    }
}
