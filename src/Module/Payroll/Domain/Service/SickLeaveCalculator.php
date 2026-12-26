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

use App\Module\Payroll\Domain\Enum\TaxResidency;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\SickLeaveCalculationInput;
use App\Module\Payroll\Domain\ValueObject\SickLeaveCalculationResult;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use InvalidArgumentException;

use function count;
use function intdiv;
use function max;
use function min;
use function sprintf;

/**
 * Расчёт пособия по временной нетрудоспособности (чистое доменное ядро):
 * средний дневной заработок за 2 расчётных года с предельными базами,
 * сравнение с МРОТ-минимумом, процент по стажу/причине, первые N дней за
 * счёт работодателя, остальные — информационно за СФР, разбивка по месяцам,
 * НДФЛ по обеим частям и взносы только на долю работодателя.
 */
final class SickLeaveCalculator
{
    private const BASIS_POINTS = 10000;
    private const AVERAGE_DAYS = 730;

    public function calculate(SickLeaveCalculationInput $input): SickLeaveCalculationResult
    {
        $start = $input->startDate->setTime(0, 0, 0);
        $end = $input->endDate->setTime(0, 0, 0);
        if ($start > $end) {
            throw new InvalidArgumentException('Sick leave start date must not be later than end date.');
        }

        $config = $input->policy->getConfigValueObject();
        $profile = $input->profile;
        $warnings = [];

        $rawYear1 = max(0, $input->earningsYear1);
        $rawYear2 = max(0, $input->earningsYear2);
        $limit1 = $config->sickLeaveBaseLimitForYear($input->referenceYear1);
        $limit2 = $config->sickLeaveBaseLimitForYear($input->referenceYear2);
        $cappedYear1 = $limit1 !== null ? min($rawYear1, $limit1) : $rawYear1;
        $cappedYear2 = $limit2 !== null ? min($rawYear2, $limit2) : $rawYear2;

        if ($input->earningsYear1Manual) {
            $warnings[] = sprintf('manual_earnings_year_%d_used', $input->referenceYear1);
        }
        if ($input->earningsYear2Manual) {
            $warnings[] = sprintf('manual_earnings_year_%d_used', $input->referenceYear2);
        }
        if ($limit1 !== null && $rawYear1 > $limit1) {
            $warnings[] = sprintf('reference_year_%d_limit_applied', $input->referenceYear1);
        }
        if ($limit2 !== null && $rawYear2 > $limit2) {
            $warnings[] = sprintf('reference_year_%d_limit_applied', $input->referenceYear2);
        }

        $totalEarnings = $cappedYear1 + $cappedYear2;
        $averageDaily = Rounding::halfUp($totalEarnings, self::AVERAGE_DAYS);

        $regionalMrot = $profile->getRegionalMrotKopecks();
        $mrotMonthly = $regionalMrot ?? $config->mrotKopecks;
        $mrotSource = $regionalMrot !== null ? 'profile' : 'policy';
        $mrotDaily = $mrotMonthly > 0
            ? Rounding::halfUp($mrotMonthly * 24, self::AVERAGE_DAYS)
            : 0;
        $mrotApplied = $mrotDaily > $averageDaily;
        $dailyBase = $mrotApplied ? $mrotDaily : $averageDaily;
        if ($mrotApplied) {
            $warnings[] = 'mrot_daily_floor_applied';
        }

        $experienceMonths = $input->experienceMonthsOverride ?? $profile->getInsuranceExperienceMonths();
        $experienceSource = $input->experienceMonthsOverride !== null ? 'manual' : 'profile';
        if ($input->experienceMonthsOverride !== null) {
            $warnings[] = 'manual_experience_override_used';
        }
        $causeRate = $config->sickLeaveCauseRateBps($input->cause);
        $rateBps = $causeRate ?? $config->sickLeaveRateForExperience($experienceMonths);
        $rateSource = $causeRate !== null ? 'cause' : 'experience';
        $dailyBenefit = Rounding::halfUp($dailyBase * $rateBps, self::BASIS_POINTS);

        $employerPaidDays = $config->sickLeaveEmployerPaidDays;
        $monthlyLimit = $config->sickLeaveMonthlyReferenceLimitKopecks;

        /** @var array<string, array{month: string, startDate: string, endDate: string, calendarDays: int, employerDays: int, sfrDays: int, rawEmployerAmount: int, rawSfrAmount: int, dates: list<array{date: string, payer: string}>}> $monthGroups */
        $monthGroups = [];
        $dayIndex = 0;
        $cursor = $start;
        while ($cursor <= $end) {
            $monthKey = $cursor->format('Y-m');
            if (!isset($monthGroups[$monthKey])) {
                $monthGroups[$monthKey] = [
                    'month' => $monthKey,
                    'startDate' => $cursor->format('Y-m-d'),
                    'endDate' => $cursor->format('Y-m-d'),
                    'calendarDays' => 0,
                    'employerDays' => 0,
                    'sfrDays' => 0,
                    'rawEmployerAmount' => 0,
                    'rawSfrAmount' => 0,
                    'dates' => [],
                ];
            }
            $payer = $dayIndex < $employerPaidDays ? 'employer' : 'sfr';
            $monthGroups[$monthKey]['calendarDays']++;
            $monthGroups[$monthKey]['endDate'] = $cursor->format('Y-m-d');
            if ($payer === 'employer') {
                $monthGroups[$monthKey]['employerDays']++;
                $monthGroups[$monthKey]['rawEmployerAmount'] += $dailyBenefit;
            } else {
                $monthGroups[$monthKey]['sfrDays']++;
                $monthGroups[$monthKey]['rawSfrAmount'] += $dailyBenefit;
            }
            $monthGroups[$monthKey]['dates'][] = ['date' => $cursor->format('Y-m-d'), 'payer' => $payer];
            $dayIndex++;
            $cursor = $cursor->modify('+1 day');
        }

        $months = [];
        $dailyDetail = [];
        $totalEmployer = 0;
        $totalSfr = 0;
        foreach ($monthGroups as $group) {
            $rawEmployer = $group['rawEmployerAmount'];
            $rawSfr = $group['rawSfrAmount'];
            $rawTotal = $rawEmployer + $rawSfr;
            $limitApplied = $monthlyLimit !== null && $rawTotal > $monthlyLimit;
            if ($limitApplied) {
                $employerAmount = $rawTotal > 0
                    ? Rounding::halfUp($rawEmployer * $monthlyLimit, $rawTotal)
                    : 0;
                $employerAmount = min($employerAmount, $monthlyLimit);
                $sfrAmount = $monthlyLimit - $employerAmount;
                $warnings[] = sprintf('sick_leave_monthly_limit_applied:%s', $group['month']);
            } else {
                $employerAmount = $rawEmployer;
                $sfrAmount = $rawSfr;
            }

            $employerDates = [];
            $sfrDates = [];
            foreach ($group['dates'] as $item) {
                if ($item['payer'] === 'employer') {
                    $employerDates[] = $item['date'];
                } else {
                    $sfrDates[] = $item['date'];
                }
            }
            $employerPerDay = self::distribute($employerAmount, count($employerDates));
            $sfrPerDay = self::distribute($sfrAmount, count($sfrDates));
            $employerIndex = 0;
            $sfrIndex = 0;
            foreach ($group['dates'] as $item) {
                if ($item['payer'] === 'employer') {
                    $amount = $employerPerDay[$employerIndex] ?? 0;
                    $employerIndex++;
                } else {
                    $amount = $sfrPerDay[$sfrIndex] ?? 0;
                    $sfrIndex++;
                }
                $dailyDetail[] = [
                    'date' => $item['date'],
                    'payer' => $item['payer'],
                    'amountKopecks' => $amount,
                ];
            }

            $totalEmployer += $employerAmount;
            $totalSfr += $sfrAmount;
            $months[] = [
                'month' => $group['month'],
                'startDate' => $group['startDate'],
                'endDate' => $group['endDate'],
                'calendarDays' => $group['calendarDays'],
                'employerDays' => $group['employerDays'],
                'sfrDays' => $group['sfrDays'],
                'rawEmployerAmount' => $rawEmployer,
                'rawSfrAmount' => $rawSfr,
                'rawTotalAmount' => $rawTotal,
                'employerAmount' => $employerAmount,
                'sfrAmount' => $sfrAmount,
                'totalAmount' => $employerAmount + $sfrAmount,
                'limitApplied' => $limitApplied,
                'limitKopecks' => $monthlyLimit,
            ];
        }

        $gross = $totalEmployer + $totalSfr;
        $residency = $profile->getTaxResidencyEnum();
        $ndflEmployerDetail = self::ndflForPart($config, $residency, $totalEmployer);
        $ndflSfrDetail = self::ndflForPart($config, $residency, $totalSfr);
        if ($input->employee->isSelfNdflPayer()) {
            $warnings[] = 'ndfl_paid_by_employee';
            $ndflEmployerDetail['tax'] = 0;
            $ndflSfrDetail['tax'] = 0;
            $ndflEmployer = 0;
            $ndflSfr = 0;
            $ndfl = 0;
            $netEmployer = $totalEmployer;
            $netSfr = $totalSfr;
        } else {
            $ndflEmployer = $ndflEmployerDetail['tax'];
            $ndflSfr = $ndflSfrDetail['tax'];
            $ndfl = $ndflEmployer + $ndflSfr;
            $netEmployer = $totalEmployer - $ndflEmployer;
            $netSfr = $totalSfr - $ndflSfr;
        }

        $tariffCode = $profile->getContributionTariffCode();
        if (!$config->hasTariff($tariffCode)) {
            $warnings[] = 'unknown_contribution_tariff_code:' . $tariffCode;
        }
        $tariff = $config->tariff($tariffCode);
        $contributionLimit = $config->contributionBaseLimitKopecks;
        $priorBaseYtd = max(0, $input->priorContributionBaseYtd);
        $priorWithin = min($priorBaseYtd, $contributionLimit);
        $remainingWithin = max(0, $contributionLimit - $priorWithin);
        $withinBase = min($totalEmployer, $remainingWithin);
        $aboveBase = $totalEmployer - $withinBase;
        $contributions = Rounding::halfUp($withinBase * $tariff['withinLimitBps'], self::BASIS_POINTS)
            + Rounding::halfUp($aboveBase * $tariff['aboveLimitBps'], self::BASIS_POINTS);

        $days = $dayIndex;
        $employerDays = min($days, $employerPaidDays);
        $sfrDays = $days - $employerDays;

        $breakdown = [
            'version' => 1,
            'calculatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
            'policy' => [
                'id' => $input->policy->getId(),
                'name' => $input->policy->getName(),
                'effectiveFrom' => $input->policy->getEffectiveFrom()->format('Y-m-d'),
            ],
            'employee' => [
                'id' => $input->employee->getId(),
                'fullName' => $input->employee->getFullName(),
                'currency' => $input->employee->getCurrency(),
            ],
            'certificateNumber' => $input->certificateNumber,
            'issueDate' => $input->issueDate->format('Y-m-d'),
            'startDate' => $start->format('Y-m-d'),
            'endDate' => $end->format('Y-m-d'),
            'cause' => $input->cause->value,
            'causeLabel' => $input->cause->label(),
            'days' => [
                'totalCalendarDays' => $days,
                'employerPaidDays' => $employerPaidDays,
                'employerDays' => $employerDays,
                'sfrDays' => $sfrDays,
            ],
            'reference' => [
                'year1' => [
                    'year' => $input->referenceYear1,
                    'earningsKopecks' => $input->earningsYear1,
                    'cappedEarningsKopecks' => $cappedYear1,
                    'limitKopecks' => $limit1,
                    'manual' => $input->earningsYear1Manual,
                ],
                'year2' => [
                    'year' => $input->referenceYear2,
                    'earningsKopecks' => $input->earningsYear2,
                    'cappedEarningsKopecks' => $cappedYear2,
                    'limitKopecks' => $limit2,
                    'manual' => $input->earningsYear2Manual,
                ],
                'totalCappedEarningsKopecks' => $totalEarnings,
                'averageDailyKopecks' => $averageDaily,
            ],
            'mrot' => [
                'monthlyKopecks' => $mrotMonthly,
                'dailyKopecks' => $mrotDaily,
                'source' => $mrotSource,
                'applied' => $mrotApplied,
            ],
            'experience' => [
                'months' => $experienceMonths,
                'source' => $experienceSource,
                'overrideMonths' => $input->experienceMonthsOverride,
                'rateBps' => $rateBps,
                'rateSource' => $rateSource,
            ],
            'daily' => [
                'baseKopecks' => $dailyBase,
                'rateBps' => $rateBps,
                'benefitKopecks' => $dailyBenefit,
                'mrotApplied' => $mrotApplied,
            ],
            'months' => $months,
            'dailyDetail' => $dailyDetail,
            'employerAmount' => $totalEmployer,
            'sfrAmount' => $totalSfr,
            'grossAmount' => $gross,
            'ndfl' => $ndfl,
            'ndflEmployer' => $ndflEmployer,
            'ndflSfr' => $ndflSfr,
            'contributions' => $contributions,
            'netAmount' => $netEmployer,
            'netSfrAmount' => $netSfr,
            'totalNetAmount' => $netEmployer + $netSfr,
            'ndflDetail' => [
                'taxResidency' => $residency->value,
                'employer' => $ndflEmployerDetail,
                'sfr' => $ndflSfrDetail,
            ],
            'contributionsDetail' => [
                'tariffCode' => $tariff['code'],
                'tariffRequestedCode' => $tariffCode,
                'withinLimitBps' => $tariff['withinLimitBps'],
                'aboveLimitBps' => $tariff['aboveLimitBps'],
                'limitKopecks' => $contributionLimit,
                'priorBaseYtd' => $priorBaseYtd,
                'base' => $totalEmployer,
                'withinLimitBase' => $withinBase,
                'aboveLimitBase' => $aboveBase,
                'withheld' => $contributions,
            ],
            'warnings' => $warnings,
        ];

        return new SickLeaveCalculationResult(
            $totalEmployer,
            $totalSfr,
            $ndfl,
            $ndflEmployer,
            $ndflSfr,
            $contributions,
            $netEmployer,
            $netSfr,
            $input->employee->getCurrency(),
            $input->policy->getId(),
            $breakdown,
            $warnings,
        );
    }

    /**
     * Распределить сумму по дням: остаток от деления — первым дням.
     *
     * @return list<int>
     */
    private static function distribute(int $total, int $days): array
    {
        if ($days <= 0) {
            return [];
        }

        $base = intdiv($total, $days);
        $remainder = $total % $days;
        $result = [];
        for ($index = 0; $index < $days; $index++) {
            $result[] = $base + ($index < $remainder ? 1 : 0);
        }

        return $result;
    }

    /**
     * НДФЛ с отдельной части пособия по политике (без годового вычета).
     *
     * @return array{mode: string, rateBps: int|null, taxableIncome: int, tax: int, brackets: list<array{upToKopecks: int|null, rateBps: int, taxableInBracket: int, tax: int}>}
     */
    private static function ndflForPart(PayrollPolicyConfig $config, TaxResidency $residency, int $amount): array
    {
        if ($amount <= 0) {
            return [
                'mode' => $residency === TaxResidency::RESIDENT ? 'progressive' : 'non_resident_flat',
                'rateBps' => $residency === TaxResidency::RESIDENT ? null : $config->nonResidentNdflBps,
                'taxableIncome' => 0,
                'tax' => 0,
                'brackets' => [],
            ];
        }

        if ($residency !== TaxResidency::RESIDENT) {
            $rate = $config->nonResidentNdflBps;
            $tax = Rounding::halfUp($amount * $rate, self::BASIS_POINTS);

            return [
                'mode' => 'non_resident_flat',
                'rateBps' => $rate,
                'taxableIncome' => $amount,
                'tax' => $tax,
                'brackets' => [[
                    'upToKopecks' => null,
                    'rateBps' => $rate,
                    'taxableInBracket' => $amount,
                    'tax' => $tax,
                ]],
            ];
        }

        $remaining = $amount;
        $tax = 0;
        $previousLimit = 0;
        $brackets = [];
        foreach ($config->ndflBrackets as $bracket) {
            if ($remaining <= 0) {
                break;
            }
            $upTo = $bracket['upToKopecks'];
            $rate = $bracket['rateBps'];
            $width = $upTo === null ? $remaining : max(0, min($remaining, $upTo - $previousLimit));
            $taxable = min($remaining, $width);
            $bracketTax = $taxable > 0 ? Rounding::halfUp($taxable * $rate, self::BASIS_POINTS) : 0;
            $tax += $bracketTax;
            $brackets[] = [
                'upToKopecks' => $upTo,
                'rateBps' => $rate,
                'taxableInBracket' => $taxable,
                'tax' => $bracketTax,
            ];
            $remaining -= $taxable;
            if ($upTo !== null) {
                $previousLimit = $upTo;
            }
        }

        return [
            'mode' => 'progressive',
            'rateBps' => null,
            'taxableIncome' => $amount,
            'tax' => $tax,
            'brackets' => $brackets,
        ];
    }
}
