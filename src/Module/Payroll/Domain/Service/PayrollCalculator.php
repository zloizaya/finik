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

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Enum\PayrollAdjustmentKind;
use App\Module\Payroll\Domain\Enum\TaxResidency;
use App\Module\Payroll\Domain\Exception\PayrollEmployeeNotWorkingException;
use App\Module\Payroll\Domain\Exception\PayrollInvalidPeriodException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\ProductionCalendarMissingException;
use App\Module\Payroll\Domain\ValueObject\PayrollAbsenceInterval;
use App\Module\Payroll\Domain\ValueObject\PayrollAmount;
use App\Module\Payroll\Domain\ValueObject\PayrollCalculationInput;
use App\Module\Payroll\Domain\ValueObject\PayrollCalculationResult;
use App\Module\Payroll\Domain\ValueObject\PayrollContractInfo;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\PayrollSickLeave;
use App\Module\Payroll\Domain\ValueObject\ProductionCalendar;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use InvalidArgumentException;

use function count;
use function max;
use function min;
use function sprintf;

/**
 * Статутный расчёт ФОТ РФ (чистое доменное ядро, без БД).
 *
 * Для RUB: оклад из активных договоров (или Employee.salary), пропорция по
 * рабочим дням производственного календаря с учётом приёма/увольнения и
 * отсутствий, прогрессивный НДФЛ нарастающим итогом с начала года, взносы
 * нарастающим итогом с предельной базой и тарифом. Для не-RUB сохраняется
 * legacy-путь (плоские 13 %/30 %) с явным предупреждением.
 */
final class PayrollCalculator
{
    public const LEGACY_NDFL_RATE_PERCENT = 13;
    public const LEGACY_CONTRIBUTION_RATE_PERCENT = 30;
    private const BASIS_POINTS = 10000;

    public function calculate(PayrollCalculationInput $input): PayrollCalculationResult
    {
        $periodStart = $input->periodStart->setTime(0, 0, 0);
        $periodEnd = $input->periodEnd->setTime(0, 0, 0);

        if ($periodStart > $periodEnd || $periodStart->format('Y-m') !== $periodEnd->format('Y-m')) {
            throw PayrollInvalidPeriodException::create();
        }

        $policy = $input->policy;
        if ($policy === null) {
            throw PayrollPolicyMissingException::forDate($periodEnd);
        }

        $calendar = $input->calendar;
        $year = (int) $periodEnd->format('Y');
        if ($calendar === null || $calendar->year !== $year) {
            throw ProductionCalendarMissingException::forYear($year);
        }

        $employee = $input->employee;
        if (!$employee->worksDuring($periodStart, $periodEnd)) {
            throw PayrollEmployeeNotWorkingException::create();
        }

        $config = $policy->getConfigValueObject();
        $profile = $input->profile;
        $warnings = [];

        $monthStart = new DateTimeImmutable($periodStart->format('Y-m-01'));
        $monthEnd = $monthStart->modify('last day of this month');
        $hireDate = $employee->getHireDate()->setTime(0, 0, 0);
        $terminationDate = $employee->getTerminationDate()?->setTime(0, 0, 0);

        $employmentStart = $periodStart > $hireDate ? $periodStart : $hireDate;
        $employmentEnd = $terminationDate !== null && $terminationDate < $periodEnd
            ? $terminationDate
            : $periodEnd;

        if ($employmentStart > $employmentEnd) {
            throw PayrollEmployeeNotWorkingException::create();
        }

        $totalWorkingDays = $calendar->workingDaysBetween($monthStart, $monthEnd);
        if ($totalWorkingDays <= 0) {
            throw new InvalidArgumentException('Production calendar has no working days in the period month.');
        }

        $workingDaysBeforeAbsences = $calendar->workingDaysBetween($employmentStart, $employmentEnd);

        $salary = $this->salarySource($employee, $input->contracts, $warnings);
        $baseMonthly = $salary['baseMonthly'];
        if ($config->mrotKopecks > 0) {
            $mrot = $profile->getRegionalMrotKopecks() ?? $config->mrotKopecks;
            if ($baseMonthly < $mrot) {
                $warnings[] = 'salary_below_mrot';
            }
        }

        $coefficientBps = $profile->getDistrictCoefficientBps() ?? $config->districtCoefficientBps;
        $coefficientSource = $profile->getDistrictCoefficientBps() !== null ? 'profile' : 'policy';
        $adjustedMonthly = Rounding::halfUp($baseMonthly * $coefficientBps, self::BASIS_POINTS);

        $absenceDetails = [];
        /** @var array<string, true> $absentDates */
        $absentDates = [];

        foreach ($input->absences as $absence) {
            $detail = $this->absenceDetail($absence, $employmentStart, $employmentEnd, $calendar, $absentDates);
            if ($detail !== null) {
                $absenceDetails[] = $detail;
            }
        }

        $sickLeaveDetails = [];
        /** @var array<string, true> $sickLeaveDates */
        $sickLeaveDates = [];
        /** @var array<string, true> $sickLeaveDedupedDates */
        $sickLeaveDedupedDates = [];
        $sickLeaveEmployerTotal = 0;
        $sfrInformationalTotal = 0;

        foreach ($input->sickLeaves as $sickLeave) {
            $detail = $this->sickLeaveDetail(
                $sickLeave,
                $periodStart,
                $periodEnd,
                $employmentStart,
                $employmentEnd,
                $calendar,
                $absentDates,
                $sickLeaveDates,
                $sickLeaveDedupedDates,
            );
            if ($detail === null) {
                continue;
            }
            $sickLeaveDetails[] = $detail;
            $sickLeaveEmployerTotal += $detail['employerAmount'];
            $sfrInformationalTotal += $detail['sfrAmount'];
        }

        $absentWorkingDays = count($absentDates);
        $sickLeaveWorkingDays = count($sickLeaveDates);
        $sickLeaveDedupedWorkingDays = count($sickLeaveDedupedDates);
        $workedWorkingDays = max(0, $workingDaysBeforeAbsences - $absentWorkingDays);
        $salaryGross = Rounding::halfUp($adjustedMonthly * $workedWorkingDays, $totalWorkingDays);

        $lines = [[
            'code' => 'salary',
            'title' => 'Оклад по производственному календарю',
            'amount' => $salaryGross,
            'taxable' => true,
            'contributionBase' => true,
        ]];

        $adjustmentTotal = 0;
        $taxableAdjustmentTotal = 0;
        $contributionAdjustmentTotal = 0;
        $adjustmentsDetail = [];

        foreach ($input->adjustments as $adjustment) {
            $signed = $adjustment->getSignedAmount();
            $adjustmentTotal += $signed;
            if ($adjustment->isTaxable()) {
                $taxableAdjustmentTotal += $signed;
            }
            if ($adjustment->isContributionBase()) {
                $contributionAdjustmentTotal += $signed;
            }

            $lines[] = [
                'code' => 'adjustment_' . $adjustment->getKind(),
                'title' => self::adjustmentTitle($adjustment->getKindEnum()),
                'adjustmentId' => $adjustment->getId(),
                'kind' => $adjustment->getKind(),
                'amount' => $signed,
                'taxable' => $adjustment->isTaxable(),
                'contributionBase' => $adjustment->isContributionBase(),
                'comment' => $adjustment->getComment(),
            ];
            $adjustmentsDetail[] = [
                'id' => $adjustment->getId(),
                'period' => $adjustment->getPeriod()->format('Y-m-d'),
                'kind' => $adjustment->getKind(),
                'amount' => $adjustment->getAmount(),
                'signedAmount' => $signed,
                'taxable' => $adjustment->isTaxable(),
                'contributionBase' => $adjustment->isContributionBase(),
                'comment' => $adjustment->getComment(),
            ];
        }

        foreach ($sickLeaveDetails as $detail) {
            if ($detail['employerAmount'] <= 0) {
                continue;
            }
            $lines[] = [
                'code' => 'sick_leave_employer',
                'title' => 'Больничный (дни работодателя)',
                'sickLeaveId' => $detail['sickLeaveId'],
                'certificateNumber' => $detail['certificateNumber'],
                'amount' => $detail['employerAmount'],
                'taxable' => true,
                'contributionBase' => true,
                'comment' => sprintf(
                    'Доля СФР информационно: %d коп. (не входит в расходы работодателя)',
                    $detail['sfrAmount'],
                ),
            ];
        }

        $totalGross = $salaryGross + $adjustmentTotal + $sickLeaveEmployerTotal;
        if ($totalGross < 0) {
            throw new InvalidArgumentException('Payroll gross amount must not be negative.');
        }

        $taxableIncome = max(0, $salaryGross + $taxableAdjustmentTotal + $sickLeaveEmployerTotal);
        $contributionBase = max(0, $salaryGross + $contributionAdjustmentTotal + $sickLeaveEmployerTotal);

        $ndflDetail = $this->calculateNdfl(
            $config,
            $profile->getTaxResidencyEnum(),
            $profile->getMonthlyNdflDeduction(),
            $taxableIncome,
            $input->priorYtd->taxableBase,
            $input->priorYtd->ndfl,
            $totalGross,
        );
        $contributionsDetail = $this->calculateContributions(
            $config,
            $profile->getContributionTariffCode(),
            $contributionBase,
            $input->priorYtd->contributionBase,
            $input->priorYtd->contributions,
            $warnings,
        );

        $ndfl = (int) $ndflDetail['withheld'];
        $contributions = (int) $contributionsDetail['withheld'];
        $net = $totalGross - $ndfl;

        $amount = new PayrollAmount(
            $totalGross,
            $ndfl,
            $contributions,
            $net,
            $employee->getCurrency(),
            1,
        );

        $breakdown = [
            'version' => 1,
            'legacy' => false,
            'calculatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
            'policy' => [
                'id' => $policy->getId(),
                'name' => $policy->getName(),
                'effectiveFrom' => $policy->getEffectiveFrom()->format('Y-m-d'),
            ],
            'employee' => [
                'id' => $employee->getId(),
                'fullName' => $employee->getFullName(),
                'currency' => $employee->getCurrency(),
                'hireDate' => $employee->getHireDate()->format('Y-m-d'),
                'terminationDate' => $employee->getTerminationDate()?->format('Y-m-d'),
            ],
            'period' => [
                'start' => $periodStart->format('Y-m-d'),
                'end' => $periodEnd->format('Y-m-d'),
                'month' => $periodStart->format('Y-m'),
            ],
            'days' => [
                'monthStart' => $monthStart->format('Y-m-d'),
                'monthEnd' => $monthEnd->format('Y-m-d'),
                'totalWorkingDaysInMonth' => $totalWorkingDays,
                'employmentStart' => $employmentStart->format('Y-m-d'),
                'employmentEnd' => $employmentEnd->format('Y-m-d'),
                'workingDaysInEmploymentPeriod' => $workingDaysBeforeAbsences,
                'absentWorkingDays' => $absentWorkingDays,
                'sickLeaveWorkingDays' => $sickLeaveWorkingDays,
                'sickLeaveDedupedWorkingDays' => $sickLeaveDedupedWorkingDays,
                'workedWorkingDays' => $workedWorkingDays,
            ],
            'salarySource' => [
                'type' => $salary['type'],
                'baseMonthlyKopecks' => $baseMonthly,
                'contracts' => $salary['contracts'],
            ],
            'districtCoefficient' => [
                'bps' => $coefficientBps,
                'source' => $coefficientSource,
                'adjustedMonthlyKopecks' => $adjustedMonthly,
            ],
            'salary' => [
                'baseMonthlyKopecks' => $baseMonthly,
                'adjustedMonthlyKopecks' => $adjustedMonthly,
                'proratedKopecks' => $salaryGross,
                'totalWorkingDays' => $totalWorkingDays,
                'workedWorkingDays' => $workedWorkingDays,
            ],
            'absences' => $absenceDetails,
            'sickLeaves' => $sickLeaveDetails,
            'sfrInformational' => [
                'amount' => $sfrInformationalTotal,
                'includedInGross' => false,
                'note' => 'Информационная часть СФР не входит в расходы и выплаты работодателя.',
            ],
            'adjustments' => $adjustmentsDetail,
            'lines' => $lines,
            'bases' => [
                'gross' => $totalGross,
                'taxableIncome' => $taxableIncome,
                'contributionBase' => $contributionBase,
                'sickLeaveEmployer' => $sickLeaveEmployerTotal,
                'sfrInformational' => $sfrInformationalTotal,
            ],
            'ndfl' => $ndflDetail,
            'contributions' => $contributionsDetail,
            'totals' => [
                'gross' => $totalGross,
                'ndfl' => $ndfl,
                'contributions' => $contributions,
                'net' => $net,
            ],
            'warnings' => $warnings,
        ];

        return new PayrollCalculationResult($amount, $breakdown, $policy->getId(), $warnings);
    }

    /**
     * Legacy-расчёт для не-RUB сотрудников: сохраняет прежнее поведение
     * (оклад × месяцы, плоские 13 %/30 %) с явным предупреждением в снимке.
     */
    public function calculateLegacyNonRub(
        Employee $employee,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): PayrollCalculationResult {
        $periodStart = $periodStart->setTime(0, 0, 0);
        $periodEnd = $periodEnd->setTime(0, 0, 0);

        if ($periodStart > $periodEnd || $periodStart->format('Y-m') !== $periodEnd->format('Y-m')) {
            throw PayrollInvalidPeriodException::create();
        }

        if (!$employee->worksDuring($periodStart, $periodEnd)) {
            throw PayrollEmployeeNotWorkingException::create();
        }

        $months = $employee->monthsInPeriod($periodStart, $periodEnd);
        if ($months < 1) {
            throw PayrollEmployeeNotWorkingException::create();
        }

        $gross = $employee->getSalary() * $months;
        $ndfl = Rounding::percentOf($gross, self::LEGACY_NDFL_RATE_PERCENT);
        $contributions = Rounding::percentOf($gross, self::LEGACY_CONTRIBUTION_RATE_PERCENT);
        $net = $gross - $ndfl;
        $currency = $employee->getCurrency();
        $warning = sprintf(
            'non_rub_currency_legacy_calculation: %s is not supported by RF statutory engine; flat 13%%/30%% applied',
            $currency,
        );
        $warnings = [$warning];

        $amount = new PayrollAmount($gross, $ndfl, $contributions, $net, $currency, $months);
        $breakdown = [
            'version' => 1,
            'legacy' => true,
            'calculatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
            'policy' => null,
            'employee' => [
                'id' => $employee->getId(),
                'fullName' => $employee->getFullName(),
                'currency' => $currency,
                'hireDate' => $employee->getHireDate()->format('Y-m-d'),
                'terminationDate' => $employee->getTerminationDate()?->format('Y-m-d'),
            ],
            'period' => [
                'start' => $periodStart->format('Y-m-d'),
                'end' => $periodEnd->format('Y-m-d'),
                'month' => $periodStart->format('Y-m'),
            ],
            'salarySource' => [
                'type' => 'employee.salary',
                'baseMonthlyKopecks' => $employee->getSalary(),
                'contracts' => [],
            ],
            'lines' => [[
                'code' => 'salary_legacy',
                'title' => 'Оклад (legacy-расчёт)',
                'amount' => $gross,
                'taxable' => true,
                'contributionBase' => true,
            ]],
            'bases' => [
                'gross' => $gross,
                'taxableIncome' => $gross,
                'contributionBase' => $gross,
            ],
            'ndfl' => [
                'mode' => 'legacy_flat',
                'rateBps' => self::LEGACY_NDFL_RATE_PERCENT * 100,
                'taxableIncome' => $gross,
                'monthlyTaxableIncome' => $gross,
                'cumulativeTaxableBase' => $gross,
                'taxCumulative' => $ndfl,
                'priorWithheld' => 0,
                'withheld' => $ndfl,
                'brackets' => [[
                    'upToKopecks' => null,
                    'rateBps' => self::LEGACY_NDFL_RATE_PERCENT * 100,
                    'taxableInBracket' => $gross,
                    'tax' => $ndfl,
                ]],
            ],
            'contributions' => [
                'mode' => 'legacy_flat',
                'tariffCode' => 'legacy',
                'withinLimitBps' => self::LEGACY_CONTRIBUTION_RATE_PERCENT * 100,
                'aboveLimitBps' => self::LEGACY_CONTRIBUTION_RATE_PERCENT * 100,
                'limitKopecks' => null,
                'withinLimitBase' => $gross,
                'aboveLimitBase' => 0,
                'base' => $gross,
                'baseYtd' => $gross,
                'cumulativeContributions' => $contributions,
                'priorContributions' => 0,
                'withheld' => $contributions,
            ],
            'totals' => [
                'gross' => $gross,
                'ndfl' => $ndfl,
                'contributions' => $contributions,
                'net' => $net,
            ],
            'warnings' => $warnings,
        ];

        return new PayrollCalculationResult($amount, $breakdown, null, $warnings);
    }

    /**
     * @param list<PayrollContractInfo> $contracts
     * @param list<string> $warnings
     * @return array{type: string, baseMonthly: int, contracts: list<array<string, mixed>>}
     */
    private function salarySource(Employee $employee, array $contracts, array &$warnings): array
    {
        if ($contracts === []) {
            return [
                'type' => 'employee.salary',
                'baseMonthly' => $employee->getSalary(),
                'contracts' => [],
            ];
        }

        $base = 0;
        $details = [];
        foreach ($contracts as $contract) {
            $base += $contract->salaryKopecks;
            $details[] = $contract->toArray();
        }

        if ($base <= 0) {
            $warnings[] = 'contract_salary_is_zero_fallback_to_employee_salary';

            return [
                'type' => 'employee.salary',
                'baseMonthly' => $employee->getSalary(),
                'contracts' => $details,
            ];
        }

        return [
            'type' => 'contract',
            'baseMonthly' => $base,
            'contracts' => $details,
        ];
    }

    /**
     * @param array<string, true> $absentDates
     * @return array<string, mixed>|null
     */
    private function absenceDetail(
        PayrollAbsenceInterval $absence,
        DateTimeImmutable $employmentStart,
        DateTimeImmutable $employmentEnd,
        ProductionCalendar $calendar,
        array &$absentDates,
    ): ?array {
        $start = $absence->startDate->setTime(0, 0, 0);
        $end = $absence->endDate->setTime(0, 0, 0);

        if ($start < $employmentStart) {
            $start = $employmentStart;
        }
        if ($end > $employmentEnd) {
            $end = $employmentEnd;
        }
        if ($start > $end) {
            return null;
        }

        $calendarDays = 0;
        $workingDays = 0;
        $cursor = $start;
        while ($cursor <= $end) {
            $calendarDays++;
            if (!$calendar->hasDay($cursor)) {
                throw ProductionCalendarMissingException::forDate($cursor);
            }
            $key = $cursor->format('Y-m-d');
            if ($calendar->workingDaysBetween($cursor, $cursor) === 1) {
                $workingDays++;
                $absentDates[$key] = true;
            }
            $cursor = $cursor->modify('+1 day');
        }

        return [
            'typeCode' => $absence->typeCode,
            'typeName' => $absence->typeName,
            'startDate' => $absence->startDate->format('Y-m-d'),
            'endDate' => $absence->endDate->format('Y-m-d'),
            'calendarDays' => $calendarDays,
            'workingDays' => $workingDays,
        ];
    }

    /**
     * Доля утверждённого больничного в периоде начисления: суммы по дням
     * работодателя/СФР и рабочие дни для уменьшения оклада. Рабочие даты
     * объединяются с отсутствиями через общий `$absentDates` (без двойного
     * вычета дней).
     *
     * @param array<string, true> $absentDates
     * @param array<string, true> $sickLeaveDates
     * @param array<string, true> $sickLeaveDedupedDates
     * @return array{sickLeaveId: int, certificateNumber: string, startDate: string, endDate: string, cause: string, employerDays: int, sfrDays: int, workingDays: int, dedupedWithAbsencesWorkingDays: int, employerAmount: int, sfrAmount: int}|null
     */
    private function sickLeaveDetail(
        PayrollSickLeave $sickLeave,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        DateTimeImmutable $employmentStart,
        DateTimeImmutable $employmentEnd,
        ProductionCalendar $calendar,
        array &$absentDates,
        array &$sickLeaveDates,
        array &$sickLeaveDedupedDates,
    ): ?array {
        $employerAmount = 0;
        $sfrAmount = 0;
        $employerDays = 0;
        $sfrDays = 0;
        $workingDays = 0;
        $dedupedWorkingDays = 0;
        $employeeWorkingDates = [];

        foreach ($sickLeave->days as $day) {
            $date = new DateTimeImmutable($day['date']);
            $date = $date->setTime(0, 0, 0);
            if (
                $date < $periodStart
                || $date > $periodEnd
                || $date < $employmentStart
                || $date > $employmentEnd
            ) {
                continue;
            }
            $key = $date->format('Y-m-d');
            if ($day['payer'] === 'employer') {
                $employerDays++;
                $employerAmount += max(0, $day['amountKopecks']);
            } else {
                $sfrDays++;
                $sfrAmount += max(0, $day['amountKopecks']);
            }
            if (!$calendar->hasDay($date)) {
                throw ProductionCalendarMissingException::forDate($date);
            }
            if ($calendar->workingDaysBetween($date, $date) === 1) {
                if (!isset($employeeWorkingDates[$key])) {
                    $employeeWorkingDates[$key] = true;
                    $workingDays++;
                    if (isset($absentDates[$key])) {
                        $dedupedWorkingDays++;
                        $sickLeaveDedupedDates[$key] = true;
                    } else {
                        $absentDates[$key] = true;
                    }
                }
                $sickLeaveDates[$key] = true;
            }
        }

        if ($employerDays === 0 && $sfrDays === 0) {
            return null;
        }

        return [
            'sickLeaveId' => $sickLeave->sickLeaveId,
            'certificateNumber' => $sickLeave->certificateNumber,
            'startDate' => $sickLeave->startDate,
            'endDate' => $sickLeave->endDate,
            'cause' => $sickLeave->cause,
            'employerDays' => $employerDays,
            'sfrDays' => $sfrDays,
            'workingDays' => $workingDays,
            'dedupedWithAbsencesWorkingDays' => $dedupedWorkingDays,
            'employerAmount' => $employerAmount,
            'sfrAmount' => $sfrAmount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function calculateNdfl(
        PayrollPolicyConfig $config,
        TaxResidency $residency,
        int $monthlyDeduction,
        int $taxableIncome,
        int $priorTaxableBase,
        int $priorWithheld,
        int $totalGross,
    ): array {
        $isResident = $residency === TaxResidency::RESIDENT;
        $deduction = $isResident ? max(0, $monthlyDeduction) : 0;
        $monthlyTaxableIncome = $isResident
            ? max(0, $taxableIncome - $deduction)
            : $taxableIncome;
        $cumulativeBase = $priorTaxableBase + $monthlyTaxableIncome;

        if ($isResident) {
            $taxCumulative = 0;
            $bracketsApplied = [];
            $previousLimit = 0;
            $remaining = $cumulativeBase;

            foreach ($config->ndflBrackets as $bracket) {
                $upTo = $bracket['upToKopecks'];
                $rate = $bracket['rateBps'];

                if ($remaining <= 0) {
                    $taxableInBracket = 0;
                } elseif ($upTo === null) {
                    $taxableInBracket = $remaining;
                } else {
                    $width = $upTo - $previousLimit;
                    $taxableInBracket = min($remaining, max(0, $width));
                }

                $tax = $taxableInBracket > 0
                    ? Rounding::halfUp($taxableInBracket * $rate, self::BASIS_POINTS)
                    : 0;
                $taxCumulative += $tax;
                $bracketsApplied[] = [
                    'upToKopecks' => $upTo,
                    'rateBps' => $rate,
                    'taxableInBracket' => $taxableInBracket,
                    'tax' => $tax,
                ];
                $remaining -= $taxableInBracket;
                if ($upTo !== null) {
                    $previousLimit = $upTo;
                }
            }

            $mode = 'progressive';
        } else {
            $rate = $config->nonResidentNdflBps;
            $taxCumulative = Rounding::halfUp($cumulativeBase * $rate, self::BASIS_POINTS);
            $bracketsApplied = [[
                'upToKopecks' => null,
                'rateBps' => $rate,
                'taxableInBracket' => $cumulativeBase,
                'tax' => $taxCumulative,
            ]];
            $mode = 'non_resident_flat';
        }

        $withheld = max(0, $taxCumulative - $priorWithheld);
        $withheld = min($totalGross, $withheld);

        return [
            'mode' => $mode,
            'taxResidency' => $residency->value,
            'monthlyDeductionKopecks' => $deduction,
            'taxableIncome' => $taxableIncome,
            'monthlyTaxableIncome' => $monthlyTaxableIncome,
            'priorTaxableBase' => $priorTaxableBase,
            'cumulativeTaxableBase' => $cumulativeBase,
            'taxCumulative' => $taxCumulative,
            'priorWithheld' => $priorWithheld,
            'withheld' => $withheld,
            'brackets' => $bracketsApplied,
        ];
    }

    /**
     * @param list<string> $warnings
     * @return array<string, mixed>
     */
    private function calculateContributions(
        PayrollPolicyConfig $config,
        string $tariffCode,
        int $base,
        int $priorBase,
        int $priorContributions,
        array &$warnings,
    ): array {
        $tariff = $config->tariff($tariffCode);
        if (!$config->hasTariff($tariffCode)) {
            $warnings[] = 'unknown_contribution_tariff_code:' . $tariffCode;
        }

        $limit = $config->contributionBaseLimitKopecks;
        $baseYtd = $priorBase + $base;
        $withinBase = min($baseYtd, $limit);
        $aboveBase = $baseYtd - $withinBase;

        $withinContribution = Rounding::halfUp(
            $withinBase * $tariff['withinLimitBps'],
            self::BASIS_POINTS,
        );
        $aboveContribution = Rounding::halfUp(
            $aboveBase * $tariff['aboveLimitBps'],
            self::BASIS_POINTS,
        );
        $cumulative = $withinContribution + $aboveContribution;
        $withheld = max(0, $cumulative - $priorContributions);

        return [
            'tariffCode' => $tariff['code'],
            'tariffRequestedCode' => $tariffCode,
            'withinLimitBps' => $tariff['withinLimitBps'],
            'aboveLimitBps' => $tariff['aboveLimitBps'],
            'limitKopecks' => $limit,
            'withinLimitBase' => $withinBase,
            'aboveLimitBase' => $aboveBase,
            'base' => $base,
            'priorBase' => $priorBase,
            'baseYtd' => $baseYtd,
            'cumulativeContributions' => $cumulative,
            'priorContributions' => $priorContributions,
            'withheld' => $withheld,
        ];
    }

    private static function adjustmentTitle(PayrollAdjustmentKind $kind): string
    {
        return match ($kind) {
            PayrollAdjustmentKind::BONUS => 'Премия',
            PayrollAdjustmentKind::DEDUCTION => 'Удержание',
            PayrollAdjustmentKind::OTHER => 'Прочее начисление',
        };
    }
}
