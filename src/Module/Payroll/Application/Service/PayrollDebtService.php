<?php

declare(strict_types=1);

namespace App\Module\Payroll\Application\Service;

use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Entity\PayrollPayout;
use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Module\Payroll\Domain\Enum\PayrollPayoutSourceType;
use App\Module\Payroll\Domain\Repository\EmployeeBenefitRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SeveranceCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollDebtServiceInterface;
use DateTimeImmutable;

use function array_filter;
use function array_map;
use function array_values;
use function max;
use function usort;

final readonly class PayrollDebtService implements PayrollDebtServiceInterface
{
    public function __construct(
        private PayrollPaymentRepositoryInterface $payments,
        private VacationCalculationRepositoryInterface $vacations,
        private EmployeeBenefitRepositoryInterface $benefits,
        private SeveranceCalculationRepositoryInterface $severances,
        private PayrollPayoutRepositoryInterface $payouts,
    ) {}

    public function report(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $employeeId = null,
        ?int $departmentId = null,
        ?string $currency = null,
    ): array {
        $payouts = $this->payouts->findAll();
        $payoutsBySource = [];
        foreach ($payouts as $payout) {
            $key = $payout->getSourceType() . ':' . $payout->getSourceId();
            $payoutsBySource[$key][] = $payout;
        }

        $items = [];
        foreach ($this->payments->findAll() as $payment) {
            $row = $this->paymentRow($payment, $payoutsBySource, $from, $to, $employeeId, $departmentId, $currency);
            if ($row !== null) {
                $items[] = $row;
            }
        }
        foreach ($this->vacations->findAll() as $vacation) {
            $row = $this->vacationRow($vacation, $payoutsBySource, $from, $to, $employeeId, $departmentId, $currency);
            if ($row !== null) {
                $items[] = $row;
            }
        }
        foreach ($this->benefits->findAll() as $benefit) {
            $row = $this->benefitRow($benefit, $payoutsBySource, $from, $to, $employeeId, $departmentId, $currency);
            if ($row !== null) {
                $items[] = $row;
            }
        }
        foreach ($this->severances->findAll() as $severance) {
            $row = $this->severanceRow($severance, $payoutsBySource, $from, $to, $employeeId, $departmentId, $currency);
            if ($row !== null) {
                $items[] = $row;
            }
        }

        usort($items, static fn(array $a, array $b): int => [
            $a['documentDate'],
            $a['employeeName'],
            $a['sourceType'],
            $a['sourceId'],
        ] <=> [
            $b['documentDate'],
            $b['employeeName'],
            $b['sourceType'],
            $b['sourceId'],
        ]);

        $totals = [];
        foreach ($items as $item) {
            $code = $item['currency'];
            $totals[$code] ??= [
                'currency' => $code,
                'accrued' => 0,
                'paid' => 0,
                'remaining' => 0,
            ];
            $totals[$code]['accrued'] += $item['accruedAmount'];
            $totals[$code]['paid'] += $item['paidAmount'];
            $totals[$code]['remaining'] += $item['remainingAmount'];
        }
        ksort($totals);

        return [
            'items' => $items,
            'totalsByCurrency' => array_values($totals),
            'total' => count($items),
        ];
    }

    /**
     * @param array<string, list<PayrollPayout>> $payoutsBySource
     *
     * @return array<string, mixed>|null
     */
    private function paymentRow(
        PayrollPayment $payment,
        array $payoutsBySource,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        ?int $employeeId,
        ?int $departmentId,
        ?string $currency,
    ): ?array {
        $id = $payment->getId();
        if ($id === null || $payment->isCancelled() || $payment->isPaid() || $payment->getRemainingAmount() <= 0) {
            return null;
        }
        $employee = $payment->getEmployee();
        if (!$this->matches($employee, $employeeId, $departmentId, $currency ?? $employee->getCurrency())) {
            return null;
        }
        if ($currency !== null && $payment->getCurrency() !== $currency) {
            return null;
        }
        $date = $payment->getPeriodStart();
        if (!$this->inRange($date, $from, $to)) {
            return null;
        }

        return $this->row(
            $payment,
            PayrollPayoutSourceType::PAYROLL->value,
            PayrollPayoutSourceType::PAYROLL->label(),
            $date->format('Y-m-d'),
            $payment->getPeriodStart()->format('Y-m-d'),
            $payment->getPeriodEnd()->format('Y-m-d'),
            $payment->getCurrency(),
            $payment->getPaidAmount(),
            $payment->getRemainingAmount(),
            $payoutsBySource[PayrollPayoutSourceType::PAYROLL->value . ':' . $id] ?? [],
        );
    }

    /**
     * @param array<string, list<PayrollPayout>> $payoutsBySource
     *
     * @return array<string, mixed>|null
     */
    private function vacationRow(
        VacationCalculation $vacation,
        array $payoutsBySource,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        ?int $employeeId,
        ?int $departmentId,
        ?string $currency,
    ): ?array {
        $id = $vacation->getId();
        if ($id === null || $vacation->getRemainingAmount() <= 0 || $vacation->isCancelled() || $vacation->isPaid()) {
            return null;
        }
        if (!$vacation->isApproved() && !$vacation->isPartiallyPaid()) {
            return null;
        }
        $employee = $vacation->getEmployee();
        if (!$this->matches($employee, $employeeId, $departmentId, $currency ?? $employee->getCurrency())) {
            return null;
        }
        $date = $vacation->getStartDate();
        if (!$this->inRange($date, $from, $to)) {
            return null;
        }

        return $this->row(
            $vacation,
            PayrollPayoutSourceType::VACATION->value,
            PayrollPayoutSourceType::VACATION->label(),
            $date->format('Y-m-d'),
            $vacation->getStartDate()->format('Y-m-d'),
            $vacation->getEndDate()->format('Y-m-d'),
            $employee->getCurrency(),
            $vacation->getPaidAmount(),
            $vacation->getRemainingAmount(),
            $payoutsBySource[PayrollPayoutSourceType::VACATION->value . ':' . $id] ?? [],
        );
    }

    /**
     * @param array<string, list<PayrollPayout>> $payoutsBySource
     *
     * @return array<string, mixed>|null
     */
    private function benefitRow(
        EmployeeBenefit $benefit,
        array $payoutsBySource,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        ?int $employeeId,
        ?int $departmentId,
        ?string $currency,
    ): ?array {
        $id = $benefit->getId();
        if ($id === null || $benefit->isInformational() || $benefit->getRemainingAmount() <= 0 || $benefit->isCancelled() || $benefit->isPaid()) {
            return null;
        }
        if (!$benefit->isApproved() && !$benefit->isPartiallyPaid()) {
            return null;
        }
        $employee = $benefit->getEmployee();
        if (!$this->matches($employee, $employeeId, $departmentId, $currency ?? $employee->getCurrency())) {
            return null;
        }
        $date = $benefit->getStartDate();
        if (!$this->inRange($date, $from, $to)) {
            return null;
        }

        return $this->row(
            $benefit,
            PayrollPayoutSourceType::BENEFIT->value,
            PayrollPayoutSourceType::BENEFIT->label(),
            $date->format('Y-m-d'),
            $benefit->getStartDate()->format('Y-m-d'),
            $benefit->getEndDate()?->format('Y-m-d'),
            $employee->getCurrency(),
            $benefit->getPaidAmount(),
            $benefit->getRemainingAmount(),
            $payoutsBySource[PayrollPayoutSourceType::BENEFIT->value . ':' . $id] ?? [],
        );
    }

    /**
     * @param array<string, list<PayrollPayout>> $payoutsBySource
     *
     * @return array<string, mixed>|null
     */
    private function severanceRow(
        SeveranceCalculation $severance,
        array $payoutsBySource,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        ?int $employeeId,
        ?int $departmentId,
        ?string $currency,
    ): ?array {
        $id = $severance->getId();
        if ($id === null || $severance->getRemainingAmount() <= 0 || $severance->isCancelled() || $severance->isPaid()) {
            return null;
        }
        if (!$severance->isApproved() && !$severance->isPartiallyPaid()) {
            return null;
        }
        $employee = $severance->getEmployee();
        if (!$this->matches($employee, $employeeId, $departmentId, $currency ?? $employee->getCurrency())) {
            return null;
        }
        $date = $severance->getTerminationDate();
        if (!$this->inRange($date, $from, $to)) {
            return null;
        }

        return $this->row(
            $severance,
            PayrollPayoutSourceType::SEVERANCE->value,
            PayrollPayoutSourceType::SEVERANCE->label(),
            $date->format('Y-m-d'),
            null,
            null,
            $employee->getCurrency(),
            $severance->getPaidAmount(),
            $severance->getRemainingAmount(),
            $payoutsBySource[PayrollPayoutSourceType::SEVERANCE->value . ':' . $id] ?? [],
        );
    }

    /**
     * @param PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation $source
     * @param list<PayrollPayout> $payouts
     *
     * @return array<string, mixed>
     */
    private function row(
        PayrollPayment|VacationCalculation|EmployeeBenefit|SeveranceCalculation $source,
        string $sourceType,
        string $sourceLabel,
        string $documentDate,
        ?string $periodStart,
        ?string $periodEnd,
        string $currency,
        int $paidAmount,
        int $remainingAmount,
        array $payouts,
    ): array {
        $employee = $source->getEmployee();
        $rows = [];
        $lastPaidAt = null;
        foreach ($payouts as $payout) {
            $rows[] = [
                'id' => $payout->getId(),
                'amount' => $payout->getAmount(),
                'paidAt' => $payout->getPaidAt()->format('Y-m-d'),
                'walletId' => $payout->getWalletId(),
                'transactionId' => $payout->getTransactionId(),
            ];
            $paidAtString = $payout->getPaidAt()->format('Y-m-d');
            if ($lastPaidAt === null || $paidAtString > $lastPaidAt) {
                $lastPaidAt = $paidAtString;
            }
        }

        return [
            'employeeId' => $employee->getId(),
            'employeeName' => $employee->getFullName(),
            'position' => $employee->getPosition(),
            'departmentId' => $employee->getDepartmentId(),
            'currency' => $currency,
            'sourceType' => $sourceType,
            'sourceLabel' => $sourceLabel,
            'sourceId' => $source->getId(),
            'documentDate' => $documentDate,
            'periodStart' => $periodStart,
            'periodEnd' => $periodEnd,
            'accruedAmount' => $source->getPayableAmount(),
            'paidAmount' => $paidAmount,
            'remainingAmount' => $remainingAmount,
            'lastPaidAt' => $lastPaidAt,
            'payouts' => $rows,
        ];
    }

    private function matches(
        \App\Module\Payroll\Domain\Entity\Employee $employee,
        ?int $employeeId,
        ?int $departmentId,
        string $currency,
    ): bool {
        if ($employeeId !== null && $employee->getId() !== $employeeId) {
            return false;
        }
        if ($departmentId !== null && $employee->getDepartmentId() !== $departmentId) {
            return false;
        }

        return $employee->getCurrency() === $currency;
    }

    private function inRange(DateTimeImmutable $date, ?DateTimeImmutable $from, ?DateTimeImmutable $to): bool
    {
        $value = $date->format('Y-m-d');
        if ($from !== null && $value < $from->format('Y-m-d')) {
            return false;
        }
        if ($to !== null && $value > $to->format('Y-m-d')) {
            return false;
        }

        return true;
    }
}
