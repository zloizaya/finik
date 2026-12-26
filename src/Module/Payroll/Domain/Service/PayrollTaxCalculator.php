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
use App\Shared\Domain\Money\Rounding;
use InvalidArgumentException;

use function intdiv;
use function max;
use function min;

/**
 * Единый расчёт НДФЛ и страховых взносов по политике ФОТ для новых начислений
 * (отпускные, пособия, расчёт при увольнении).
 */
final class PayrollTaxCalculator
{
    public const BASIS_POINTS = 10000;

    /**
     * @return array<string, mixed>
     */
    public function ndfl(
        PayrollPolicyConfig $config,
        TaxResidency $residency,
        int $monthlyDeduction,
        int $taxableIncome,
        int $priorTaxableBase = 0,
        int $priorWithheld = 0,
    ): array {
        $taxableIncome = max(0, $taxableIncome);
        $priorTaxableBase = max(0, $priorTaxableBase);
        $priorWithheld = max(0, $priorWithheld);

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
        $withheld = min($taxableIncome, $withheld);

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
    public function contributions(
        PayrollPolicyConfig $config,
        string $tariffCode,
        int $base,
        int $priorBase = 0,
        int $priorContributions = 0,
        array &$warnings = [],
    ): array {
        if ($base < 0) {
            throw new InvalidArgumentException('Contribution base must not be negative.');
        }
        $tariff = $config->tariff($tariffCode);
        if (!$config->hasTariff($tariffCode)) {
            $warnings[] = 'unknown_contribution_tariff_code:' . $tariffCode;
        }

        $limit = $config->contributionBaseLimitKopecks;
        $priorBase = max(0, $priorBase);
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
        $withheld = max(0, $cumulative - max(0, $priorContributions));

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
            'priorContributions' => max(0, $priorContributions),
            'withheld' => $withheld,
        ];
    }

    /**
     * Подбирает минимальную гросс-сумму, при которой на руки после удержания
     * НДФЛ остаётся не меньше targetNet (вспомогательный расчёт; оклад в ФОТ — гросс).
     */
    public function grossUp(
        PayrollPolicyConfig $config,
        TaxResidency $residency,
        int $monthlyDeduction,
        int $targetNet,
        int $priorTaxableBase = 0,
        int $priorWithheld = 0,
    ): int {
        if ($targetNet < 0) {
            throw new InvalidArgumentException('Target net amount must not be negative.');
        }
        if ($targetNet === 0) {
            return 0;
        }

        $low = 0;
        $high = $targetNet;
        $attempts = 0;
        while ($this->netAfterNdfl($config, $residency, $monthlyDeduction, $high, $priorTaxableBase, $priorWithheld) < $targetNet) {
            $low = $high + 1;
            if ($high > intdiv(PHP_INT_MAX, 2)) {
                throw new InvalidArgumentException('Unable to gross up target net amount.');
            }
            $high *= 2;
            $attempts++;
            if ($attempts > 64) {
                throw new InvalidArgumentException('Unable to gross up target net amount.');
            }
        }

        while ($low < $high) {
            $mid = $low + intdiv($high - $low, 2);
            if ($this->netAfterNdfl($config, $residency, $monthlyDeduction, $mid, $priorTaxableBase, $priorWithheld) >= $targetNet) {
                $high = $mid;
            } else {
                $low = $mid + 1;
            }
        }

        return $low;
    }

    private function netAfterNdfl(
        PayrollPolicyConfig $config,
        TaxResidency $residency,
        int $monthlyDeduction,
        int $gross,
        int $priorTaxableBase,
        int $priorWithheld,
    ): int {
        $ndfl = $this->ndfl($config, $residency, $monthlyDeduction, $gross, $priorTaxableBase, $priorWithheld);

        return $gross - (int) $ndfl['withheld'];
    }
}
