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

use App\Module\Payroll\Domain\Enum\BenefitKind;
use App\Module\Payroll\Domain\Enum\BenefitMode;
use App\Module\Payroll\Domain\ValueObject\BenefitCalculationInput;
use App\Module\Payroll\Domain\ValueObject\BenefitCalculationResult;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use InvalidArgumentException;

use function count;
use function intdiv;
use function max;
use function min;
use function sprintf;

/**
 * Расчёт пособий:
 * - беременность и роды: 2 года / (730 − исключённые дни), лимиты и МРОТ,
 *   100 %, 140/156/194 дня по политике;
 * - уход за ребёнком до 1,5 лет: 40 % среднего месячного заработка,
 *   минимум по порядку ребёнка, максимум, график по месяцам (18 месяцев).
 *
 * Информационный режим (по умолчанию) не создаёт налоговых/расходных эффектов;
 * режим работодателя начисляет НДФЛ/взносы по настройкам политики.
 */
final class BenefitCalculator
{
    private const BASIS_POINTS = 10000;

    public function __construct(
        private readonly PayrollTaxCalculator $taxCalculator = new PayrollTaxCalculator(),
    ) {
    }

    public function calculate(BenefitCalculationInput $input): BenefitCalculationResult
    {
        $start = $input->startDate->setTime(0, 0, 0);
        $config = $input->config;
        $profile = $input->profile;
        $warnings = [];

        $limit1 = $config->benefitBaseLimitForYear((int) $start->format('Y') - 2);
        $limit2 = $config->benefitBaseLimitForYear((int) $start->format('Y') - 1);
        $year1 = max(0, $input->earningsYear1);
        $year2 = max(0, $input->earningsYear2);
        $capped1 = $limit1 !== null ? min($year1, $limit1) : $year1;
        $capped2 = $limit2 !== null ? min($year2, $limit2) : $year2;
        if ($input->earningsYear1Manual) {
            $warnings[] = 'manual_earnings_year_' . ((int) $start->format('Y') - 2) . '_used';
        }
        if ($input->earningsYear2Manual) {
            $warnings[] = 'manual_earnings_year_' . ((int) $start->format('Y') - 1) . '_used';
        }
        if ($limit1 !== null && $year1 > $limit1) {
            $warnings[] = 'reference_year_' . ((int) $start->format('Y') - 2) . '_limit_applied';
        }
        if ($limit2 !== null && $year2 > $limit2) {
            $warnings[] = 'reference_year_' . ((int) $start->format('Y') - 1) . '_limit_applied';
        }

        $totalEarnings = $capped1 + $capped2;
        $denominator = max(1, $config->benefitDenominatorDays - $input->excludedDays);
        if ($input->excludedDays > 0) {
            $warnings[] = 'excluded_days_applied';
        }
        $averageDaily = Rounding::halfUp($totalEarnings, $denominator);

        $regionalMrot = $profile->getRegionalMrotKopecks();
        $mrotMonthly = $regionalMrot ?? $config->mrotKopecks;
        $mrotDaily = $mrotMonthly > 0
            ? Rounding::halfUp($mrotMonthly * 24, 730)
            : 0;

        if ($input->kind === BenefitKind::MATERNITY) {
            $days = match ($input->maternityCase) {
                'complicated' => $config->maternityDaysComplicated,
                'multiple' => $config->maternityDaysMultiple,
                default => $config->maternityDaysDefault,
            };
            if ($input->endDate !== null) {
                $end = $input->endDate->setTime(0, 0, 0);
                if ($end < $start) {
                    throw new InvalidArgumentException('Benefit end date must not be earlier than start date.');
                }
                $days = (int) $start->diff($end)->days + 1;
            } else {
                $end = $start->modify('+' . ($days - 1) . ' days');
            }

            $mrotApplied = $mrotDaily > $averageDaily;
            $dailyBase = $mrotApplied ? $mrotDaily : $averageDaily;
            if ($mrotApplied) {
                $warnings[] = 'mrot_daily_floor_applied';
            }
            $dailyBenefit = Rounding::halfUp($dailyBase * self::BASIS_POINTS, self::BASIS_POINTS);
            $rawTotal = $dailyBenefit * $days;

            // Разбиваем сумму по месяцам пропорционально календарным дням.
            $monthGroups = self::splitDaysByMonth($start, $end);
            $rawAccruals = [];
            foreach ($monthGroups as $group) {
                $rawAccruals[] = [
                    'monthStart' => $group['monthStart'],
                    'monthEnd' => $group['monthEnd'],
                    'periodStart' => $group['startDate'],
                    'periodEnd' => $group['endDate'],
                    'days' => $group['days'],
                    // Вес для пропорциональной разбивки — календарные дни месяца.
                    'grossAmount' => $group['days'],
                ];
            }
            $rawAccruals = self::distribute($rawTotal, $rawAccruals, 'grossAmount');
            $breakdownBase = [
                'kind' => 'maternity',
                'maternityCase' => $input->maternityCase,
                'days' => $days,
                'startDate' => $start->format('Y-m-d'),
                'endDate' => $end->format('Y-m-d'),
                'reference' => [
                    'year1' => ['year' => (int) $start->format('Y') - 2, 'earningsKopecks' => $year1, 'cappedKopecks' => $capped1, 'limitKopecks' => $limit1],
                    'year2' => ['year' => (int) $start->format('Y') - 1, 'earningsKopecks' => $year2, 'cappedKopecks' => $capped2, 'limitKopecks' => $limit2],
                    'totalEarningsKopecks' => $totalEarnings,
                    'excludedDays' => $input->excludedDays,
                    'denominatorDays' => $denominator,
                ],
                'averageDailyKopecks' => $averageDaily,
                'mrot' => [
                    'monthlyKopecks' => $mrotMonthly,
                    'dailyKopecks' => $mrotDaily,
                    'source' => $regionalMrot !== null ? 'profile' : 'policy',
                    'applied' => $mrotApplied,
                ],
                'dailyBenefitKopecks' => $dailyBenefit,
                'rateBps' => self::BASIS_POINTS,
            ];
            $rawTotalAmount = $rawTotal;
            $accrualRows = $rawAccruals;
        } else {
            $endLimit = $start->modify('+18 months -1 day');
            $end = $input->endDate !== null ? $input->endDate->setTime(0, 0, 0) : $endLimit;
            if ($end < $start) {
                throw new InvalidArgumentException('Benefit end date must not be earlier than start date.');
            }
            if ($end > $endLimit) {
                $end = $endLimit;
                $warnings[] = 'childcare_capped_at_18_months';
            }
            $averageMonthly = Rounding::halfUp($averageDaily * 304, 10);
            $rateBps = $config->childcareRateBps;
            $rawMonthly = Rounding::halfUp($averageMonthly * $rateBps, self::BASIS_POINTS);
            $minAmount = $input->childOrder === 1
                ? $config->childcareMinFirstKopecks
                : $config->childcareMinSecondKopecks;
            $clampedMin = false;
            $clampedMax = false;
            if ($rawMonthly < $minAmount) {
                $rawMonthly = $minAmount;
                $clampedMin = true;
                $warnings[] = 'childcare_min_applied';
            }
            if ($config->childcareMaxKopecks > 0 && $rawMonthly > $config->childcareMaxKopecks) {
                $rawMonthly = $config->childcareMaxKopecks;
                $clampedMax = true;
                $warnings[] = 'childcare_max_applied';
            }

            $monthGroups = self::splitDaysByMonth($start, $end);
            $rawAccruals = [];
            $rawTotalAmount = 0;
            foreach ($monthGroups as $group) {
                $daysInMonth = (int) (new DateTimeImmutable($group['monthStart']))->format('t');
                $amount = $group['days'] >= $daysInMonth
                    ? $rawMonthly
                    : Rounding::halfUp($rawMonthly * $group['days'], $daysInMonth);
                $rawTotalAmount += $amount;
                $rawAccruals[] = [
                    'monthStart' => $group['monthStart'],
                    'monthEnd' => $group['monthEnd'],
                    'periodStart' => $group['startDate'],
                    'periodEnd' => $group['endDate'],
                    'days' => $group['days'],
                    'grossAmount' => $amount,
                ];
            }
            $breakdownBase = [
                'kind' => 'childcare',
                'childOrder' => $input->childOrder,
                'startDate' => $start->format('Y-m-d'),
                'endDate' => $end->format('Y-m-d'),
                'reference' => [
                    'year1' => ['year' => (int) $start->format('Y') - 2, 'earningsKopecks' => $year1, 'cappedKopecks' => $capped1, 'limitKopecks' => $limit1],
                    'year2' => ['year' => (int) $start->format('Y') - 1, 'earningsKopecks' => $year2, 'cappedKopecks' => $capped2, 'limitKopecks' => $limit2],
                    'totalEarningsKopecks' => $totalEarnings,
                    'excludedDays' => $input->excludedDays,
                    'denominatorDays' => $denominator,
                ],
                'averageDailyKopecks' => $averageDaily,
                'averageMonthlyKopecks' => $averageMonthly,
                'rateBps' => $rateBps,
                'rawMonthlyKopecks' => $rawMonthly,
                'minApplied' => $clampedMin,
                'maxApplied' => $clampedMax,
                'minKopecks' => $minAmount,
                'maxKopecks' => $config->childcareMaxKopecks > 0 ? $config->childcareMaxKopecks : null,
            ];
            $accrualRows = $rawAccruals;
        }

        if ($input->manualAmountKopecks !== null) {
            $rawTotalAmount = max(0, $input->manualAmountKopecks);
            $accrualRows = self::distribute($rawTotalAmount, $accrualRows, 'grossAmount');
            $warnings[] = 'manual_amount_override_used';
        }

        $informational = $input->mode === BenefitMode::INFORMATIONAL;
        $employerAmount = $informational ? 0 : $rawTotalAmount;
        $informationalAmount = $informational ? $rawTotalAmount : 0;
        $taxableIncome = 0;
        $ndflDetail = null;
        $contributionsDetail = null;
        $ndfl = 0;
        $contributions = 0;
        $net = 0;
        if (!$informational) {
            $selfNdfl = $input->employee->isSelfNdflPayer();
            $taxableIncome = $config->benefitEmployerNdflTaxable ? $rawTotalAmount : 0;
            if ($selfNdfl) {
                $warnings[] = 'ndfl_paid_by_employee';
                $ndflDetail = [
                    'mode' => 'self_paid',
                    'monthlyDeductionKopecks' => $profile->getMonthlyNdflDeduction(),
                    'monthlyTaxableIncome' => 0,
                    'cumulativeTaxableBase' => 0,
                    'taxCumulative' => 0,
                    'priorWithheld' => 0,
                    'withheld' => 0,
                    'brackets' => [],
                ];
                $ndfl = 0;
            } else {
                $ndflDetail = $this->taxCalculator->ndfl(
                    $config,
                    $profile->getTaxResidencyEnum(),
                    $profile->getMonthlyNdflDeduction(),
                    $taxableIncome,
                    $input->priorTaxableBase,
                    $input->priorNdfl,
                );
                $ndfl = (int) $ndflDetail['withheld'];
            }
            $contributionBase = $config->benefitEmployerContributionBase ? $rawTotalAmount : 0;
            $contributionsDetail = $this->taxCalculator->contributions(
                $config,
                $profile->getContributionTariffCode(),
                $contributionBase,
                $input->priorContributionBase,
                $input->priorContributions,
                $warnings,
            );
            $contributions = (int) $contributionsDetail['withheld'];
            $net = $employerAmount - $ndfl;
        }

        // Для неинформационных пособий распределяем НДФЛ/взносы по строкам графика.
        $accruals = [];
        $countRows = count($accrualRows);
        $remainingNdfl = $ndfl;
        $remainingContrib = $contributions;
        $remainingNet = $net;
        foreach ($accrualRows as $index => $row) {
            $rowGross = max(0, (int) $row['grossAmount']);
            if ($index === $countRows - 1) {
                $rowNdfl = $remainingNdfl;
                $rowContrib = $remainingContrib;
                $rowNet = $remainingNet;
            } elseif ($informational) {
                $rowNdfl = 0;
                $rowContrib = 0;
                $rowNet = 0;
            } else {
                $rowNdfl = $rawTotalAmount > 0
                    ? Rounding::halfUp($ndfl * $rowGross, $rawTotalAmount)
                    : 0;
                $rowContrib = $rawTotalAmount > 0
                    ? Rounding::halfUp($contributions * $rowGross, $rawTotalAmount)
                    : 0;
                $rowNdfl = min($rowNdfl, $remainingNdfl);
                $rowContrib = min($rowContrib, $remainingContrib);
                $rowNet = max(0, $rowGross - $rowNdfl);
                $remainingNdfl -= $rowNdfl;
                $remainingContrib -= $rowContrib;
                $remainingNet = max(0, $remainingNet - $rowNet);
            }
            if ($index === $countRows - 1) {
                $remainingNdfl = 0;
                $remainingContrib = 0;
                $remainingNet = 0;
            }
            $accruals[] = [
                'monthStart' => $row['monthStart'],
                'monthEnd' => $row['monthEnd'],
                'periodStart' => $row['periodStart'],
                'periodEnd' => $row['periodEnd'],
                'days' => (int) $row['days'],
                'grossAmount' => $rowGross,
                'ndfl' => max(0, $rowNdfl),
                'contributions' => max(0, $rowContrib),
                'netAmount' => $informational ? 0 : max(0, $rowNet),
                'isInformational' => $informational,
            ];
        }

        $breakdown = [
            'version' => 1,
            'calculatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
            'mode' => $input->mode->value,
            'isInformational' => $informational,
            'employee' => [
                'id' => $input->employee->getId(),
                'fullName' => $input->employee->getFullName(),
                'currency' => $input->employee->getCurrency(),
            ],
            'benefit' => $breakdownBase,
            'manualAmountKopecks' => $input->manualAmountKopecks,
            'grossAmountKopecks' => $rawTotalAmount,
            'informationalAmountKopecks' => $informationalAmount,
            'employerAmountKopecks' => $employerAmount,
            'taxableIncomeKopecks' => $taxableIncome,
            'ndfl' => $ndflDetail,
            'contributions' => $contributionsDetail,
            'totals' => [
                'gross' => $rawTotalAmount,
                'informational' => $informationalAmount,
                'employer' => $employerAmount,
                'ndfl' => $ndfl,
                'contributions' => $contributions,
                'net' => $net,
            ],
            'warnings' => $warnings,
        ];

        return new BenefitCalculationResult(
            $rawTotalAmount,
            $informationalAmount,
            $employerAmount,
            $ndfl,
            $contributions,
            $net,
            $taxableIncome,
            $input->employee->getCurrency(),
            $input->policyId,
            $accruals,
            $breakdown,
            $warnings,
        );
    }

    /**
     * @return list<array{monthStart: string, monthEnd: string, startDate: string, endDate: string, days: int}>
     */
    private static function splitDaysByMonth(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $groups = [];
        $cursor = $start;
        while ($cursor <= $end) {
            $monthKey = $cursor->format('Y-m');
            if (!isset($groups[$monthKey])) {
                $monthStart = new DateTimeImmutable($cursor->format('Y-m-01'));
                $groups[$monthKey] = [
                    'monthStart' => $monthStart->format('Y-m-d'),
                    'monthEnd' => $monthStart->modify('last day of this month')->format('Y-m-d'),
                    'startDate' => $cursor->format('Y-m-d'),
                    'endDate' => $cursor->format('Y-m-d'),
                    'days' => 0,
                ];
            }
            $groups[$monthKey]['endDate'] = $cursor->format('Y-m-d');
            $groups[$monthKey]['days']++;
            $cursor = $cursor->modify('+1 day');
        }

        return array_values($groups);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function distribute(int $total, array $rows, string $field): array
    {
        $count = count($rows);
        if ($count === 0) {
            return $rows;
        }
        if ($total <= 0) {
            foreach ($rows as $index => $row) {
                $rows[$index][$field] = 0;
            }
            return array_values($rows);
        }

        $weights = [];
        $weightSum = 0;
        foreach ($rows as $row) {
            $weight = max(0, (int) ($row[$field] ?? 0));
            $weights[] = $weight;
            $weightSum += $weight;
        }

        $assigned = 0;
        if ($weightSum <= 0) {
            $base = intdiv($total, $count);
            $remainder = $total - $base * $count;
            foreach ($rows as $index => $row) {
                $value = $base + ($index < $remainder ? 1 : 0);
                $rows[$index][$field] = $value;
                $assigned += $value;
            }
            return array_values($rows);
        }

        foreach ($rows as $index => $row) {
            $value = Rounding::halfUp($total * $weights[$index], $weightSum);
            $rows[$index][$field] = $value;
            $assigned += $value;
        }
        $diff = $total - $assigned;
        if ($diff !== 0) {
            $last = $count - 1;
            $rows[$last][$field] = max(0, (int) $rows[$last][$field] + $diff);
        }

        return array_values($rows);
    }
}
