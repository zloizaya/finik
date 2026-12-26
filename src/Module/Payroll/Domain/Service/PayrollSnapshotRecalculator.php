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
use App\Module\Payroll\Domain\ValueObject\PayrollAmount;
use App\Module\Payroll\Domain\ValueObject\PayrollCalculationResult;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\PayrollYearToDate;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use Throwable;

use function is_array;
use function is_int;
use function is_string;
use function in_array;
use function max;
use function preg_match;

/**
 * Пересчитывает старый снимок начисления (оклад трактовался как гросс)
 * в новую семантику оклада «на руки» (net → gross). Используется data-миграцией
 * и не зависит от репозиториев: все входные данные берутся из breakdown.
 */
final readonly class PayrollSnapshotRecalculator
{
    public function __construct(
        private PayrollTaxCalculator $taxCalculator = new PayrollTaxCalculator(),
    ) {
    }

    /**
     * @param array<array-key, mixed> $breakdown
     */
    public function recalculate(
        array $breakdown,
        PayrollPolicyConfig $config,
        PayrollYearToDate $priorYtd,
        ?int $policyId,
    ): ?PayrollCalculationResult {
        if (in_array($breakdown['salarySemantics'] ?? null, ['net', 'gross'], true)) {
            return null;
        }

        if (($breakdown['legacy'] ?? false) === true) {
            return $this->recalculateLegacy($breakdown);
        }

        return $this->recalculateRegular($breakdown, $config, $priorYtd, $policyId);
    }

    /**
     * @param array<array-key, mixed> $breakdown
     */
    private function recalculateRegular(
        array $breakdown,
        PayrollPolicyConfig $config,
        PayrollYearToDate $priorYtd,
        ?int $policyId,
    ): ?PayrollCalculationResult {
        $salarySource = self::arrayValue($breakdown, 'salarySource');
        $salary = self::arrayValue($breakdown, 'salary');
        $district = self::arrayValue($breakdown, 'districtCoefficient');
        $ndfl = self::arrayValue($breakdown, 'ndfl');
        $contributions = self::arrayValue($breakdown, 'contributions');
        $employee = self::arrayValue($breakdown, 'employee');
        $bases = self::arrayValue($breakdown, 'bases');
        if (
            $salarySource === null
            || $salary === null
            || $district === null
            || $ndfl === null
            || $contributions === null
            || $employee === null
            || $bases === null
        ) {
            return null;
        }

        $currency = self::stringValue($employee, 'currency');
        $baseMonthlyNet = self::intValue($salarySource, 'baseMonthlyKopecks');
        if ($currency === null || $baseMonthlyNet === null || $baseMonthlyNet < 0) {
            return null;
        }

        $residencyRaw = self::stringValue($ndfl, 'taxResidency');
        if ($residencyRaw === null) {
            return null;
        }
        try {
            $residency = TaxResidency::from($residencyRaw);
        } catch (Throwable) {
            return null;
        }
        $monthlyDeduction = self::intValue($ndfl, 'monthlyDeductionKopecks') ?? 0;
        $tariffCode = self::stringValue($contributions, 'tariffRequestedCode')
            ?? self::stringValue($contributions, 'tariffCode')
            ?? 'default';
        $coefficientBps = self::intValue($district, 'bps') ?? $config->districtCoefficientBps;

        $days = self::arrayValue($breakdown, 'days') ?? [];
        $workedDays = self::intValue($salary, 'workedWorkingDays')
            ?? self::intValue($days, 'workedWorkingDays');
        $totalDays = self::intValue($salary, 'totalWorkingDays')
            ?? self::intValue($days, 'totalWorkingDaysInMonth');
        if ($workedDays === null || $totalDays === null || $workedDays < 0 || $totalDays <= 0) {
            return null;
        }

        $adjustments = $breakdown['adjustments'] ?? [];
        if (!is_array($adjustments)) {
            return null;
        }
        $adjustmentTotal = 0;
        $taxableAdjustmentTotal = 0;
        $contributionAdjustmentTotal = 0;
        foreach ($adjustments as $adjustment) {
            if (!is_array($adjustment)) {
                return null;
            }
            $signed = self::intValue($adjustment, 'signedAmount');
            if ($signed === null) {
                return null;
            }
            $adjustmentTotal += $signed;
            if (($adjustment['taxable'] ?? false) === true) {
                $taxableAdjustmentTotal += $signed;
            }
            if (($adjustment['contributionBase'] ?? false) === true) {
                $contributionAdjustmentTotal += $signed;
            }
        }

        $adjustedMonthlyNet = Rounding::halfUp($baseMonthlyNet * $coefficientBps, PayrollTaxCalculator::BASIS_POINTS);
        $adjustedMonthlyGross = $this->taxCalculator->grossUp(
            $config,
            $residency,
            $monthlyDeduction,
            $adjustedMonthlyNet,
            $priorYtd->taxableBase,
            $priorYtd->ndfl,
        );
        $salaryNetProrated = Rounding::halfUp($adjustedMonthlyNet * $workedDays, $totalDays);
        $salaryGross = $this->taxCalculator->grossUp(
            $config,
            $residency,
            $monthlyDeduction,
            $salaryNetProrated,
            $priorYtd->taxableBase,
            $priorYtd->ndfl,
        );

        $lines = $breakdown['lines'] ?? null;
        if (!is_array($lines)) {
            return null;
        }
        $salaryLineFound = false;
        $sickLeaveLineTotal = 0;
        $updatedLines = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                return null;
            }
            $code = $line['code'] ?? null;
            if ($code === 'salary') {
                $salaryLineFound = true;
                $line['amount'] = $salaryGross;
            } elseif ($code === 'sick_leave_employer') {
                $amount = self::intValue($line, 'amount');
                if ($amount === null) {
                    return null;
                }
                $sickLeaveLineTotal += $amount;
            }
            $updatedLines[] = $line;
        }
        if (!$salaryLineFound) {
            return null;
        }
        $lines = $updatedLines;
        $sickLeaveEmployerTotal = self::intValue($bases, 'sickLeaveEmployer') ?? $sickLeaveLineTotal;

        $totalGross = $salaryGross + $adjustmentTotal + $sickLeaveEmployerTotal;
        if ($totalGross < 0) {
            return null;
        }
        $taxableIncome = max(0, $salaryGross + $taxableAdjustmentTotal + $sickLeaveEmployerTotal);
        $contributionBase = max(0, $salaryGross + $contributionAdjustmentTotal + $sickLeaveEmployerTotal);

        $warnings = self::stringList($breakdown['warnings'] ?? []);
        $ndflDetail = $this->taxCalculator->ndfl(
            $config,
            $residency,
            $monthlyDeduction,
            $taxableIncome,
            $priorYtd->taxableBase,
            $priorYtd->ndfl,
        );
        $contributionsDetail = $this->taxCalculator->contributions(
            $config,
            $tariffCode,
            $contributionBase,
            $priorYtd->contributionBase,
            $priorYtd->contributions,
            $warnings,
        );

        $ndflWithheld = (int) $ndflDetail['withheld'];
        $contributionsWithheld = (int) $contributionsDetail['withheld'];
        $net = $totalGross - $ndflWithheld;
        $amount = new PayrollAmount(
            $totalGross,
            $ndflWithheld,
            $contributionsWithheld,
            $net,
            $currency,
            1,
        );

        /** @var array<string, mixed> $newBreakdown */
        $newBreakdown = $breakdown;
        $newBreakdown['version'] = 2;
        $newBreakdown['salarySemantics'] = 'net';
        $newBreakdown['calculatedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
        $newBreakdown['districtCoefficient'] = [
            'bps' => $coefficientBps,
            'source' => $district['source'] ?? 'policy',
            'adjustedMonthlyKopecks' => $adjustedMonthlyNet,
            'adjustedMonthlyNetKopecks' => $adjustedMonthlyNet,
            'adjustedMonthlyGrossKopecks' => $adjustedMonthlyGross,
        ];
        $newBreakdown['salary'] = [
            'baseMonthlyKopecks' => $baseMonthlyNet,
            'adjustedMonthlyKopecks' => $adjustedMonthlyNet,
            'proratedKopecks' => $salaryGross,
            'totalWorkingDays' => $totalDays,
            'workedWorkingDays' => $workedDays,
            'baseMonthlyNetKopecks' => $baseMonthlyNet,
            'adjustedMonthlyNetKopecks' => $adjustedMonthlyNet,
            'adjustedMonthlyGrossKopecks' => $adjustedMonthlyGross,
            'proratedNetKopecks' => $salaryNetProrated,
            'proratedGrossKopecks' => $salaryGross,
        ];
        $newBreakdown['lines'] = $lines;
        $newBreakdown['bases'] = [
            'gross' => $totalGross,
            'taxableIncome' => $taxableIncome,
            'contributionBase' => $contributionBase,
            'sickLeaveEmployer' => $sickLeaveEmployerTotal,
            'sfrInformational' => self::intValue($bases, 'sfrInformational') ?? 0,
        ];
        $newBreakdown['ndfl'] = $ndflDetail;
        $newBreakdown['contributions'] = $contributionsDetail;
        $newBreakdown['totals'] = [
            'gross' => $totalGross,
            'ndfl' => $ndflWithheld,
            'contributions' => $contributionsWithheld,
            'net' => $net,
        ];
        $newBreakdown['warnings'] = $warnings;

        return new PayrollCalculationResult($amount, $newBreakdown, $policyId, $warnings);
    }

    /**
     * @param array<array-key, mixed> $breakdown
     */
    private function recalculateLegacy(array $breakdown): ?PayrollCalculationResult
    {
        $employee = self::arrayValue($breakdown, 'employee');
        $totals = self::arrayValue($breakdown, 'totals');
        if ($employee === null || $totals === null) {
            return null;
        }
        $currency = self::stringValue($employee, 'currency');
        $targetNet = self::intValue($totals, 'gross');
        if ($currency === null || $targetNet === null || $targetNet < 0) {
            return null;
        }

        $lines = $breakdown['lines'] ?? null;
        if (!is_array($lines)) {
            return null;
        }
        $salaryLineFound = false;

        $gross = $this->taxCalculator->grossUp(
            self::legacyPolicyConfig(),
            TaxResidency::RESIDENT,
            0,
            $targetNet,
        );
        $updatedLines = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                return null;
            }
            if (($line['code'] ?? null) === 'salary_legacy') {
                $salaryLineFound = true;
                $line['amount'] = $gross;
            }
            $updatedLines[] = $line;
        }
        if (!$salaryLineFound) {
            return null;
        }
        $lines = $updatedLines;

        $ndfl = Rounding::percentOf($gross, PayrollCalculator::LEGACY_NDFL_RATE_PERCENT);
        $contributions = Rounding::percentOf($gross, PayrollCalculator::LEGACY_CONTRIBUTION_RATE_PERCENT);
        $net = $gross - $ndfl;
        $amount = new PayrollAmount($gross, $ndfl, $contributions, $net, $currency, 1);

        $ndflRateBps = PayrollCalculator::LEGACY_NDFL_RATE_PERCENT * 100;
        $contributionRateBps = PayrollCalculator::LEGACY_CONTRIBUTION_RATE_PERCENT * 100;
        $warnings = self::stringList($breakdown['warnings'] ?? []);

        /** @var array<string, mixed> $newBreakdown */
        $newBreakdown = $breakdown;
        $newBreakdown['version'] = 2;
        $newBreakdown['salarySemantics'] = 'net';
        $newBreakdown['calculatedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
        $newBreakdown['lines'] = $lines;
        $newBreakdown['bases'] = [
            'gross' => $gross,
            'taxableIncome' => $gross,
            'contributionBase' => $gross,
        ];
        $newBreakdown['ndfl'] = [
            'mode' => 'legacy_flat',
            'rateBps' => $ndflRateBps,
            'taxableIncome' => $gross,
            'monthlyTaxableIncome' => $gross,
            'cumulativeTaxableBase' => $gross,
            'taxCumulative' => $ndfl,
            'priorWithheld' => 0,
            'withheld' => $ndfl,
            'brackets' => [[
                'upToKopecks' => null,
                'rateBps' => $ndflRateBps,
                'taxableInBracket' => $gross,
                'tax' => $ndfl,
            ]],
        ];
        $newBreakdown['contributions'] = [
            'mode' => 'legacy_flat',
            'tariffCode' => 'legacy',
            'withinLimitBps' => $contributionRateBps,
            'aboveLimitBps' => $contributionRateBps,
            'limitKopecks' => null,
            'withinLimitBase' => $gross,
            'aboveLimitBase' => 0,
            'base' => $gross,
            'baseYtd' => $gross,
            'cumulativeContributions' => $contributions,
            'priorContributions' => 0,
            'withheld' => $contributions,
        ];
        $newBreakdown['totals'] = [
            'gross' => $gross,
            'ndfl' => $ndfl,
            'contributions' => $contributions,
            'net' => $net,
        ];
        $newBreakdown['warnings'] = $warnings;

        return new PayrollCalculationResult($amount, $newBreakdown, null, $warnings);
    }

    private static function legacyPolicyConfig(): PayrollPolicyConfig
    {
        return PayrollPolicyConfig::fromArray([
            'ndflBrackets' => [[
                'upToKopecks' => null,
                'rateBps' => PayrollCalculator::LEGACY_NDFL_RATE_PERCENT * 100,
            ]],
            'contributionBaseLimitKopecks' => 0,
            'contributionTariffs' => [[
                'code' => 'default',
                'withinLimitBps' => PayrollCalculator::LEGACY_CONTRIBUTION_RATE_PERCENT * 100,
                'aboveLimitBps' => PayrollCalculator::LEGACY_CONTRIBUTION_RATE_PERCENT * 100,
            ]],
        ]);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>|null
     */
    private static function arrayValue(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function intValue(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function stringValue(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $item) {
            if (is_string($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }
}
