<?php

declare(strict_types=1);

namespace App\Module\Payroll\Application\Service;

use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Exception\ProductionCalendarMissingException;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollAveragePayment;
use App\Module\Payroll\Domain\ValueObject\ProductionCalendar;
use DateTimeImmutable;

use function is_array;
use function is_int;
use function max;
use function sprintf;

/**
 * Общие выборки по начислениям для отпускных, пособий и расчёта при увольнении.
 */
final readonly class PayrollEarningsSupport
{
    public function __construct(
        private PayrollPaymentRepositoryInterface $payments,
        private ProductionCalendarRepositoryInterface $calendars,
    ) {
    }

    /**
     * @return list<PayrollAveragePayment>
     */
    public function paymentsForWindow(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $result = [];
        foreach ($this->payments->findAll($employeeId, null, $from, $to) as $payment) {
            $result[] = new PayrollAveragePayment(
                (int) $payment->getId(),
                $payment->getPeriodStart(),
                $payment->getPeriodEnd(),
                max(0, $payment->getGrossAmount()),
                $payment->getBreakdown(),
                $payment->getStatus(),
            );
        }

        return $result;
    }

    public function referenceEarningsContributionBase(int $employeeId, int $year): int
    {
        $total = 0;
        foreach ($this->payments->findYearForEmployee($employeeId, $year) as $payment) {
            if ($payment->isCancelled()) {
                continue;
            }
            $total += self::contributionBase($payment);
        }

        return $total;
    }

    /**
     * @return array{taxableBase: int, ndfl: int, contributionBase: int, contributions: int}
     */
    public function priorYearToDate(int $employeeId, int $year, DateTimeImmutable $beforeDate): array
    {
        $cutoff = $beforeDate->format('Y-m-d');
        $taxableBase = 0;
        $ndfl = 0;
        $contributionBase = 0;
        $contributions = 0;
        foreach ($this->payments->findYearForEmployee($employeeId, $year) as $payment) {
            if ($payment->isCancelled()) {
                continue;
            }
            if ($payment->getPeriodEnd()->format('Y-m-d') >= $cutoff) {
                continue;
            }
            $taxableBase += self::taxableIncome($payment);
            $ndfl += $payment->getNdfl();
            $contributionBase += self::contributionBase($payment);
            $contributions += $payment->getContributions();
        }

        return [
            'taxableBase' => $taxableBase,
            'ndfl' => $ndfl,
            'contributionBase' => $contributionBase,
            'contributions' => $contributions,
        ];
    }

    public function workingDaysInWindow(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): int {
        $from = $from->setTime(0, 0, 0);
        $to = $to->setTime(0, 0, 0);
        if ($from > $to) {
            return 0;
        }
        $total = 0;
        $startYear = (int) $from->format('Y');
        $endYear = (int) $to->format('Y');
        for ($year = $startYear; $year <= $endYear; $year++) {
            $days = $this->calendars->findByYear($year);
            if ($days === []) {
                throw ProductionCalendarMissingException::forYear($year);
            }
            $calendar = ProductionCalendar::fromDays($year, $days);
            $segmentStart = max($from, new DateTimeImmutable(sprintf('%04d-01-01', $year)));
            $segmentEnd = min($to, new DateTimeImmutable(sprintf('%04d-12-31', $year)));
            if ($segmentStart <= $segmentEnd) {
                $total += $calendar->workingDaysBetween($segmentStart, $segmentEnd);
            }
        }

        return $total;
    }

    public static function contributionBase(PayrollPayment $payment): int
    {
        $breakdown = $payment->getBreakdown();
        if (is_array($breakdown) && is_array($breakdown['bases'] ?? null)) {
            $base = $breakdown['bases']['contributionBase'] ?? null;
            if (is_int($base)) {
                return max(0, $base);
            }
        }

        return max(0, $payment->getGrossAmount());
    }

    public static function taxableIncome(PayrollPayment $payment): int
    {
        $breakdown = $payment->getBreakdown();
        if (is_array($breakdown) && is_array($breakdown['bases'] ?? null)) {
            $base = $breakdown['bases']['taxableIncome'] ?? null;
            if (is_int($base)) {
                return max(0, $base);
            }
        }

        return max(0, $payment->getGrossAmount());
    }
}
