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
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SeveranceCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollDebtServiceInterface;
use DateTimeImmutable;

use function array_filter;
use function array_values;
use function ceil;
use function max;
use function mb_stripos;
use function ksort;
use function usort;

final readonly class PayrollDebtService implements PayrollDebtServiceInterface
{
    public function __construct(
        private PayrollPaymentRepositoryInterface $payments,
        private VacationCalculationRepositoryInterface $vacations,
        private EmployeeBenefitRepositoryInterface $benefits,
        private SeveranceCalculationRepositoryInterface $severances,
        private PayrollPayoutRepositoryInterface $payouts,
        private ?EmployeeRepositoryInterface $employees = null,
        private ?WalletRepositoryInterface $wallets = null,
    ) {}

    public function report(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $employeeId = null,
        ?int $departmentId = null,
        ?string $currency = null,
        string $display = 'net',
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
                'grossAccrued' => 0,
                'grossPaid' => 0,
                'grossRemaining' => 0,
            ];
            $totals[$code]['accrued'] += $item['accruedAmount'];
            $totals[$code]['paid'] += $item['paidAmount'];
            $totals[$code]['remaining'] += $item['remainingAmount'];
            $totals[$code]['grossAccrued'] += $item['grossAmount'];
            $totals[$code]['grossPaid'] += $item['grossPaidAmount'];
            $totals[$code]['grossRemaining'] += $item['grossRemainingAmount'];
        }
        ksort($totals);

        return [
            'items' => $items,
            'totalsByCurrency' => array_values($totals),
            'total' => count($items),
        ];
    }

    /** @return array<string, mixed> */
    public function employeesReport(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $employeeId = null,
        ?int $departmentId = null,
        ?string $currency = null,
        ?string $status = null,
        ?string $search = null,
        string $sort = 'employeeName',
        string $order = 'asc',
        int $page = 1,
        int $perPage = 50,
        string $display = 'net',
    ): array {
        $report = $this->report($from, $to, $employeeId, $departmentId, $currency);
        $items = $this->aggregateEmployees($report['items'], $status, $search);
        usort($items, static function (array $left, array $right) use ($sort, $order, $display): int {
            $isGross = $display === 'gross';
            $result = match ($sort) {
                'documents' => $left['documentsCount'] <=> $right['documentsCount'],
                'accrued' => $isGross ? ($left['grossAccruedAmount'] <=> $right['grossAccruedAmount']) : ($left['accruedAmount'] <=> $right['accruedAmount']),
                'paid' => $isGross ? ($left['grossPaidAmount'] <=> $right['grossPaidAmount']) : ($left['paidAmount'] <=> $right['paidAmount']),
                'remaining' => $isGross ? ($left['grossRemainingAmount'] <=> $right['grossRemainingAmount']) : ($left['remainingAmount'] <=> $right['remainingAmount']),
                'lastPayment' => ($left['lastPaidAt'] ?? '') <=> ($right['lastPaidAt'] ?? ''),
                default => strcasecmp((string) $left['employeeName'], (string) $right['employeeName']),
            };
            return $order === 'desc' ? -$result : $result;
        });

        $totals = [];
        $documentsTotal = 0;
        foreach ($items as $item) {
            $cur = (string) $item['currency'];
            $totals[$cur] ??= ['currency' => $cur, 'accrued' => 0, 'paid' => 0, 'remaining' => 0, 'grossAccrued' => 0, 'grossPaid' => 0, 'grossRemaining' => 0, 'employeesCount' => 0, 'documentsCount' => 0];
            $totals[$cur]['accrued'] += (int) $item['accruedAmount'];
            $totals[$cur]['paid'] += (int) $item['paidAmount'];
            $totals[$cur]['remaining'] += (int) $item['remainingAmount'];
            $totals[$cur]['grossAccrued'] += (int) $item['grossAccruedAmount'];
            $totals[$cur]['grossPaid'] += (int) $item['grossPaidAmount'];
            $totals[$cur]['grossRemaining'] += (int) $item['grossRemainingAmount'];
            $totals[$cur]['employeesCount']++;
            $totals[$cur]['documentsCount'] += (int) $item['documentsCount'];
            $documentsTotal += (int) $item['documentsCount'];
        }
        ksort($totals);

        $total = count($items);
        $perPage = max(1, min(200, $perPage));
        $page = max(1, $page);
        $pages = $total === 0 ? 0 : (int) ceil($total / $perPage);
        $slice = array_slice($items, ($page - 1) * $perPage, $perPage);

        return [
            'items' => $slice,
            'totalsByCurrency' => array_values($totals),
            'total' => $total,
            'documentsTotal' => $documentsTotal,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => $pages,
        ];
    }

    public function employeeDetail(
        int $employeeId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?string $currency = null,
        ?string $status = null,
        string $display = 'net',
    ): array {
        $employee = $this->employees?->findById($employeeId);
        if ($this->employees !== null && $employee === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }

        $report = $this->report($from, $to, $employeeId, null, $currency, $display);
        $documents = $report['items'];
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $filteredDocuments = array_values(array_filter($documents, static function (array $doc) use ($status, $today): bool {
            if ($status === 'overdue') {
                $due = (string) ($doc['periodEnd'] ?? $doc['documentDate']);
                return (int) $doc['remainingAmount'] > 0 && $due < $today;
            }
            if ($status === 'partially_paid') {
                return (int) $doc['paidAmount'] > 0 && (int) $doc['remainingAmount'] > 0;
            }
            return true;
        }));

        $summary = $this->summarizeEmployee($filteredDocuments, $today);
        $payments = [];
        foreach ($filteredDocuments as $doc) {
            foreach ($doc['payouts'] as $payout) {
                $walletId = $payout['walletId'];
                $wallet = $walletId !== null ? $this->wallets?->findById((int) $walletId) : null;
                $payments[] = [
                    'id' => $payout['id'],
                    'amount' => $payout['amount'],
                    'paidAt' => $payout['paidAt'],
                    'sourceType' => $doc['sourceType'],
                    'sourceLabel' => $doc['sourceLabel'],
                    'sourceId' => $doc['sourceId'],
                    'documentLabel' => $doc['sourceLabel'] . ' #' . $doc['sourceId'],
                    'walletId' => $walletId,
                    'walletName' => $wallet?->getName(),
                    'transactionId' => $payout['transactionId'],
                    'authorName' => null,
                ];
            }
        }
        usort($payments, static function (array $left, array $right): int {
            return [$right['paidAt'], $right['id']] <=> [$left['paidAt'], $left['id']];
        });

        $first = $documents[0] ?? null;
        return [
            'employee' => [
                'id' => $employee?->getId() ?? $employeeId,
                'fullName' => $employee?->getFullName() ?? ($first['employeeName'] ?? ''),
                'position' => $employee?->getPosition() ?? ($first['position'] ?? ''),
                'departmentId' => $employee?->getDepartmentId() ?? ($first['departmentId'] ?? null),
                'currency' => $currency ?? ($first['currency'] ?? $employee?->getCurrency()),
            ],
            'summary' => $summary,
            'documents' => $filteredDocuments,
            'payments' => $payments,
            'totalsByCurrency' => $report['totalsByCurrency'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $documents
     * @return list<array<string, mixed>>
     */
    private function aggregateEmployees(array $documents, ?string $status, ?string $search): array
    {
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $groups = [];
        foreach ($documents as $doc) {
            $key = $doc['employeeId'] . '|' . $doc['currency'];
            $groups[$key][] = $doc;
        }
        $items = [];
        foreach ($groups as $docs) {
            $first = $docs[0];
            $summary = $this->summarizeEmployee($docs, $today);
            if ($status === 'overdue' && !$summary['hasOverdue']) {
                continue;
            }
            if ($status === 'partially_paid' && !$summary['hasPartial']) {
                continue;
            }
            if ($search !== null && $search !== '') {
                $haystack = ((string) $first['employeeName']) . ' ' . ((string) $first['position']);
                if (mb_stripos($haystack, $search) === false) {
                    continue;
                }
            }
            $items[] = [
                'employeeId' => $first['employeeId'],
                'employeeName' => $first['employeeName'],
                'position' => $first['position'],
                'departmentId' => $first['departmentId'],
                'currency' => $first['currency'],
                'documentsCount' => $summary['documentsCount'],
                'accruedAmount' => $summary['accruedAmount'],
                'paidAmount' => $summary['paidAmount'],
                'remainingAmount' => $summary['remainingAmount'],
                'grossAccruedAmount' => $summary['grossAccruedAmount'],
                'grossPaidAmount' => $summary['grossPaidAmount'],
                'grossRemainingAmount' => $summary['grossRemainingAmount'],
                'lastPaidAt' => $summary['lastPaidAt'],
                'lastPaymentAmount' => $summary['lastPaymentAmount'],
                'hasOverdue' => $summary['hasOverdue'],
                'hasPartial' => $summary['hasPartial'],
                'status' => $summary['status'],
            ];
        }
        return $items;
    }

    /**
     * @param list<array<string, mixed>> $documents
     * @return array{accruedAmount:int, paidAmount:int, remainingAmount:int, grossAccruedAmount:int, grossPaidAmount:int, grossRemainingAmount:int, documentsCount:int, lastPaidAt:?string, lastPaymentAmount:int, hasOverdue:bool, hasPartial:bool, status:string}
     */
    private function summarizeEmployee(array $documents, string $today): array
    {
        $accrued = 0;
        $paid = 0;
        $remaining = 0;
        $grossAccrued = 0;
        $grossPaid = 0;
        $grossRemaining = 0;
        $hasOverdue = false;
        $hasPartial = false;
        $lastPaidAt = null;
        $lastPaymentAmount = 0;
        foreach ($documents as $doc) {
            $docRemaining = (int) $doc['remainingAmount'];
            $docPaid = (int) $doc['paidAmount'];
            $accrued += (int) $doc['accruedAmount'];
            $paid += $docPaid;
            $remaining += $docRemaining;
            $grossAccrued += (int) $doc['grossAmount'];
            $grossPaid += (int) $doc['grossPaidAmount'];
            $grossRemaining += (int) $doc['grossRemainingAmount'];
            if ($docRemaining > 0 && $docPaid > 0) {
                $hasPartial = true;
            }
            $due = (string) ($doc['periodEnd'] ?? $doc['documentDate']);
            if ($docRemaining > 0 && $due < $today) {
                $hasOverdue = true;
            }
            foreach ($doc['payouts'] as $payout) {
                $date = (string) $payout['paidAt'];
                if ($lastPaidAt === null || $date > $lastPaidAt) {
                    $lastPaidAt = $date;
                    $lastPaymentAmount = (int) $payout['amount'];
                } elseif ($date === $lastPaidAt) {
                    $lastPaymentAmount += (int) $payout['amount'];
                }
            }
        }
        $status = $hasOverdue ? 'overdue' : ($hasPartial ? 'partially_paid' : 'has_debt');
        return [
            'accruedAmount' => $accrued,
            'paidAmount' => $paid,
            'remainingAmount' => $remaining,
            'grossAccruedAmount' => $grossAccrued,
            'grossPaidAmount' => $grossPaid,
            'grossRemainingAmount' => $grossRemaining,
            'documentsCount' => count($documents),
            'lastPaidAt' => $lastPaidAt,
            'lastPaymentAmount' => $lastPaymentAmount,
            'hasOverdue' => $hasOverdue,
            'hasPartial' => $hasPartial,
            'status' => $status,
        ];
    }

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
        $gross = $source->getGrossAmount();
        $payable = $source->getPayableAmount();
        $grossParts = $this->grossBreakdown($gross, $payable, $paidAmount, $remainingAmount);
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
            'accruedAmount' => $payable,
            'grossAmount' => $gross,
            'grossPaidAmount' => $grossParts['grossPaidAmount'],
            'grossRemainingAmount' => $grossParts['grossRemainingAmount'],
            'paidAmount' => $paidAmount,
            'remainingAmount' => $remainingAmount,
            'lastPaidAt' => $lastPaidAt,
            'payouts' => $rows,
        ];
    }

    /**
     * @return array{grossPaidAmount:int,grossRemainingAmount:int}
     */
    private function grossBreakdown(int $gross, int $payable, int $paid, int $remaining): array
    {
        $grossRemaining = $remaining <= 0
            ? 0
            : (($payable <= 0 || $remaining >= $payable)
                ? $gross
                : intdiv($gross * $remaining + intdiv($payable, 2), $payable));
        $grossPaid = $paid <= 0 ? 0 : max(0, $gross - $grossRemaining);

        return [
            'grossPaidAmount' => $grossPaid,
            'grossRemainingAmount' => $grossRemaining,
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
