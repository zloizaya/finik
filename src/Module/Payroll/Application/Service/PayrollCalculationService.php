<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Payroll\Application\Service;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Entity\PayrollAdjustment;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\ProductionCalendarMissingException;
use App\Module\Payroll\Domain\Repository\EmployeePayrollProfileRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollAdjustmentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use App\Module\Payroll\Domain\Repository\SickLeaveRepositoryInterface;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollAbsenceProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollCalculationServiceInterface;
use App\Module\Payroll\Domain\Service\PayrollCalculator;
use App\Module\Payroll\Domain\Service\PayrollContractProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollDealKpiProviderInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollAbsenceInterval;
use App\Module\Payroll\Domain\ValueObject\PayrollCalculationInput;
use App\Module\Payroll\Domain\ValueObject\PayrollCalculationResult;
use App\Module\Payroll\Domain\ValueObject\PayrollSickLeave;
use App\Module\Payroll\Domain\ValueObject\PayrollYearToDate;
use App\Module\Payroll\Domain\ValueObject\ProductionCalendar;
use DateTimeImmutable;

use function ctype_digit;
use function max;
use function is_array;
use function is_int;
use function is_string;

final readonly class PayrollCalculationService implements PayrollCalculationServiceInterface
{
    public function __construct(
        private PayrollPolicyRepositoryInterface $policies,
        private ProductionCalendarRepositoryInterface $calendars,
        private EmployeePayrollProfileRepositoryInterface $profiles,
        private PayrollAdjustmentRepositoryInterface $adjustments,
        private PayrollPaymentRepositoryInterface $payments,
        private PayrollCalculator $calculator,
        private ?PayrollContractProviderInterface $contractProvider = null,
        private ?PayrollAbsenceProviderInterface $absenceProvider = null,
        private ?SickLeaveRepositoryInterface $sickLeaves = null,
        private ?VacationCalculationRepositoryInterface $vacations = null,
        private ?PayrollDealKpiProviderInterface $dealKpiProvider = null,
    ) {
    }

    public function calculate(
        Employee $employee,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        ?int $excludePaymentId = null,
        bool $considerAbsences = true,
    ): PayrollCalculationResult {
        $periodStart = $periodStart->setTime(0, 0, 0);
        $periodEnd = $periodEnd->setTime(0, 0, 0);

        if ($employee->getCurrency() !== 'RUB') {
            return $this->calculator->calculateLegacyNonRub($employee, $periodStart, $periodEnd);
        }

        $policy = $this->policies->findEffectiveForDate($periodEnd);
        if ($policy === null) {
            throw PayrollPolicyMissingException::forDate($periodEnd);
        }

        $year = (int) $periodEnd->format('Y');
        $calendarDays = $this->calendars->findByYear($year);
        if ($calendarDays === []) {
            throw ProductionCalendarMissingException::forYear($year);
        }
        $calendar = ProductionCalendar::fromDays($year, $calendarDays);

        $employeeId = (int) $employee->getId();
        $profile = $this->profiles->findByEmployeeId($employeeId)
            ?? EmployeePayrollProfile::defaultsForEmployee($employeeId);
        $adjustments = $this->adjustments->findForEmployeeAndPeriod($employeeId, $periodStart, $periodEnd);
        $contracts = $this->contractProvider?->activeContractsForEmployee($employeeId, $periodStart, $periodEnd) ?? [];
        $absences = $this->absenceProvider?->absencesForEmployee($employeeId, $periodStart, $periodEnd) ?? [];
        $absences = $this->mergeVacationAbsences($employeeId, $periodStart, $periodEnd, $absences);
        $sickLeaves = $this->approvedSickLeaves($employeeId, $periodStart, $periodEnd);
        $priorYtd = $this->yearToDate($employeeId, $year, $periodEnd, $excludePaymentId);

        $dealKpiDeals = [];
        $dealKpiUnavailable = false;
        $dealKpiNoUserLink = false;
        $dealKpiWarnings = [];
        if ($profile->getDealKpiRateBps() > 0) {
            $userId = $employee->getUserId();
            if ($userId === null) {
                $dealKpiNoUserLink = true;
            } elseif ($this->dealKpiProvider !== null) {
                $kpiResult = $this->dealKpiProvider->wonDealsForEmployee(
                    (int) $userId,
                    $employee->getCurrency(),
                    $periodStart,
                    $periodEnd,
                );
                if ($kpiResult === null) {
                    $dealKpiUnavailable = true;
                } else {
                    $dealKpiDeals = $kpiResult->deals;
                    $dealKpiWarnings = $kpiResult->warnings;
                }
            } else {
                $dealKpiUnavailable = true;
            }
        }

        return $this->calculator->calculate(new PayrollCalculationInput(
            $employee,
            $periodStart,
            $periodEnd,
            $policy,
            $calendar,
            $profile,
            $adjustments,
            $contracts,
            $absences,
            $priorYtd,
            $sickLeaves,
            $considerAbsences,
            $dealKpiDeals,
            $dealKpiUnavailable,
            $dealKpiNoUserLink,
            $dealKpiWarnings,
        ));
    }

    /**
     * Утверждённые/выплаченные отпуска вычитаются из рабочих дней оклада без
     * двойного учёта связанного отсутствия (Absence) или совпадающего периода.
     *
     * @param list<PayrollAbsenceInterval> $absences
     * @return list<PayrollAbsenceInterval>
     */
    private function mergeVacationAbsences(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        array $absences,
    ): array {
        if ($this->vacations === null) {
            return $absences;
        }
        $absenceIds = [];
        foreach ($absences as $absence) {
            if ($absence->absenceId !== null) {
                $absenceIds[$absence->absenceId] = true;
            }
        }
        foreach ($this->vacations->findApprovedOverlapping($employeeId, $periodStart, $periodEnd) as $vacation) {
            $absenceId = $vacation->getAbsenceId();
            if ($absenceId !== null && isset($absenceIds[$absenceId])) {
                continue;
            }
            $covered = false;
            foreach ($absences as $absence) {
                if (
                    $absence->startDate->format('Y-m-d') === $vacation->getStartDate()->format('Y-m-d')
                    && $absence->endDate->format('Y-m-d') === $vacation->getEndDate()->format('Y-m-d')
                ) {
                    $covered = true;
                    break;
                }
            }
            if ($covered) {
                continue;
            }
            $absences[] = new PayrollAbsenceInterval(
                $vacation->getStartDate(),
                $vacation->getEndDate(),
                'vacation',
                'Отпуск',
            );
        }

        return $absences;
    }

    /**
     * @return list<PayrollSickLeave>
     */
    private function approvedSickLeaves(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): array {
        if ($this->sickLeaves === null) {
            return [];
        }

        $result = [];
        foreach ($this->sickLeaves->findApprovedOverlapping($employeeId, $periodStart, $periodEnd) as $sickLeave) {
            $breakdown = $sickLeave->getBreakdown();
            $daily = is_array($breakdown) && is_array($breakdown['dailyDetail'] ?? null)
                ? $breakdown['dailyDetail']
                : [];
            $days = [];
            foreach ($daily as $day) {
                if (!is_array($day)) {
                    continue;
                }
                $date = $day['date'] ?? null;
                $payer = $day['payer'] ?? null;
                $amount = $day['amountKopecks'] ?? null;
                if (!is_string($date) || !is_string($payer) || !is_int($amount)) {
                    continue;
                }
                $days[] = [
                    'date' => $date,
                    'payer' => $payer,
                    'amountKopecks' => max(0, $amount),
                ];
            }
            $result[] = new PayrollSickLeave(
                (int) $sickLeave->getId(),
                $sickLeave->getCertificateNumber(),
                $sickLeave->getStartDate()->format('Y-m-d'),
                $sickLeave->getEndDate()->format('Y-m-d'),
                $sickLeave->getCause(),
                $days,
            );
        }

        return $result;
    }

    private function yearToDate(
        int $employeeId,
        int $year,
        DateTimeImmutable $periodEnd,
        ?int $excludePaymentId,
    ): PayrollYearToDate {
        $taxableBase = 0;
        $ndfl = 0;
        $contributionBase = 0;
        $contributions = 0;

        $currentEnd = $periodEnd->format('Y-m-d');
        foreach ($this->payments->findYearForEmployee($employeeId, $year, $excludePaymentId) as $payment) {
            if ($payment->isCancelled()) {
                continue;
            }
            if ($payment->getPeriodEnd()->format('Y-m-d') >= $currentEnd) {
                continue;
            }

            $breakdown = $payment->getBreakdown();
            $paymentTaxable = self::breakdownInt($breakdown, 'ndfl', 'monthlyTaxableIncome', $payment->getGrossAmount());
            $paymentContributionBase = self::breakdownInt($breakdown, 'contributions', 'base', $payment->getGrossAmount());

            $taxableBase += $paymentTaxable;
            $ndfl += $payment->getNdfl();
            $contributionBase += $paymentContributionBase;
            $contributions += $payment->getContributions();
        }

        return new PayrollYearToDate($taxableBase, $ndfl, $contributionBase, $contributions);
    }

    /**
     * @param array<array-key, mixed>|null $breakdown
     */
    private static function breakdownInt(?array $breakdown, string $section, string $key, int $fallback): int
    {
        if (is_array($breakdown[$section] ?? null)) {
            $value = $breakdown[$section][$key] ?? null;
            if (is_int($value)) {
                return $value;
            }
            if (is_string($value) && ctype_digit($value)) {
                return (int) $value;
            }
        }

        return $fallback;
    }
}
