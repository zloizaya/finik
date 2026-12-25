<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Presenter;

use App\Module\Payroll\Domain\Enum\PayrollPayoutSourceType;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;

use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Repository\BenefitAccrualRepositoryInterface;
use App\Api\Shared\Presenter\PresenterInterface;

/**
 * @implements PresenterInterface<EmployeeBenefit>
 */
final readonly class BenefitPresenter implements PresenterInterface
{
    public function __construct(
        private BenefitAccrualRepositoryInterface $accruals,
        private PayrollPayoutRepositoryInterface $payoutRepository,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof EmployeeBenefit) {
            return [];
        }
        $employee = $value->getEmployee();
        $accrualRows = [];
        $benefitId = $value->getId();
        if ($benefitId !== null) {
            foreach ($this->accruals->findByBenefitId($benefitId) as $row) {
                $accrualRows[] = [
                    'id' => $row->getId(),
                    'benefitId' => $row->getBenefitId(),
                    'monthStart' => $row->getMonthStart()->format('Y-m-d'),
                    'monthEnd' => $row->getMonthEnd()->format('Y-m-d'),
                    'periodStart' => $row->getPeriodStart()->format('Y-m-d'),
                    'periodEnd' => $row->getPeriodEnd()->format('Y-m-d'),
                    'days' => $row->getDays(),
                    'grossAmount' => $row->getGrossAmount(),
                    'ndfl' => $row->getNdfl(),
                    'contributions' => $row->getContributions(),
                    'netAmount' => $row->getNetAmount(),
                    'isInformational' => $row->isInformational(),
                ];
            }
        }

        return [
            'id' => $benefitId,
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'kind' => $value->getKind(),
            'kindLabel' => $value->getKindEnum()->label(),
            'mode' => $value->getMode(),
            'modeLabel' => $value->getModeEnum()->label(),
            'isInformational' => $value->isInformational(),
            'affectsPayroll' => $value->getModeEnum()->affectsPayroll(),
            'startDate' => $value->getStartDate()->format('Y-m-d'),
            'endDate' => $value->getEndDate()?->format('Y-m-d'),
            'maternityCase' => $value->getMaternityCase(),
            'childOrder' => $value->getChildOrder(),
            'days' => $value->getDays(),
            'status' => $value->getStatus(),
            'statusLabel' => $value->getStatusEnum()->label(),
            'policyId' => $value->getPolicyId(),
            'manualEarningsYear1Kopecks' => $value->getManualEarningsYear1Kopecks(),
            'manualEarningsYear2Kopecks' => $value->getManualEarningsYear2Kopecks(),
            'manualExcludedDays' => $value->getManualExcludedDays(),
            'manualAmountKopecks' => $value->getManualAmountKopecks(),
            'grossAmount' => $value->getGrossAmount(),
            'informationalAmount' => $value->getInformationalAmount(),
            'employerAmount' => $value->getEmployerAmount(),
            'ndfl' => $value->getNdfl(),
            'contributions' => $value->getContributions(),
            'netAmount' => $value->getNetAmount(),
            'deductionAmount' => $value->getDeductionAmount(),
            'payableAmount' => $value->getPayableAmount(),
            'paidAmount' => $value->getPaidAmount(),
            'remainingAmount' => $value->getRemainingAmount(),
            'payouts' => $this->presentPayouts(PayrollPayoutSourceType::BENEFIT->value, (int) $value->getId()),
            'taxableIncome' => $value->getTaxableIncome(),
            'currency' => $employee->getCurrency(),
            'accruals' => $accrualRows,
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
