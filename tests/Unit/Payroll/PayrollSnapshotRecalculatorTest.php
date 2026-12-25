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

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Service\PayrollSnapshotRecalculator;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\PayrollYearToDate;
use Codeception\Test\Unit;

final class PayrollSnapshotRecalculatorTest extends Unit
{
    public function testRecalculatesRegularSnapshotFromGrossToNetSemantics(): void
    {
        $recalculator = new PayrollSnapshotRecalculator();
        $result = $recalculator->recalculate(
            $this->oldRegularBreakdown(),
            $this->config(),
            new PayrollYearToDate(),
            77,
        );

        $this->assertNotNull($result);
        $this->assertSame(17241379, $result->amount->gross);
        $this->assertSame(2241379, $result->amount->ndfl);
        $this->assertSame(5172414, $result->amount->contributions);
        $this->assertSame(15000000, $result->amount->net);
        $this->assertSame(77, $result->policyId);
        $this->assertSame(2, $result->breakdown['version']);
        $this->assertSame('net', $result->breakdown['salarySemantics']);
        $this->assertSame(17241379, $result->breakdown['lines'][0]['amount']);
        $this->assertSame(15000000, $result->breakdown['salary']['proratedNetKopecks']);
        $this->assertSame(17241379, $result->breakdown['salary']['proratedGrossKopecks']);
        $this->assertSame(17241379, $result->breakdown['totals']['gross']);
        $this->assertSame(15000000, $result->breakdown['totals']['net']);
    }

    public function testSkipsAlreadyMigratedSnapshot(): void
    {
        $breakdown = $this->oldRegularBreakdown();
        $breakdown['salarySemantics'] = 'net';

        $result = (new PayrollSnapshotRecalculator())->recalculate(
            $breakdown,
            $this->config(),
            new PayrollYearToDate(),
            null,
        );

        $this->assertNull($result);
    }

    public function testRecalculatesLegacyNonRubSnapshot(): void
    {
        $result = (new PayrollSnapshotRecalculator())->recalculate(
            [
                'version' => 1,
                'legacy' => true,
                'employee' => ['currency' => 'USD'],
                'salarySource' => ['type' => 'employee.salary', 'baseMonthlyKopecks' => 1000000],
                'lines' => [['code' => 'salary_legacy', 'title' => 'Оклад (legacy-расчёт)', 'amount' => 1000000]],
                'totals' => ['gross' => 1000000, 'ndfl' => 130000, 'contributions' => 300000, 'net' => 870000],
            ],
            $this->config(),
            new PayrollYearToDate(),
            null,
        );

        $this->assertNotNull($result);
        $this->assertSame(1149425, $result->amount->gross);
        $this->assertSame(149425, $result->amount->ndfl);
        $this->assertSame(344828, $result->amount->contributions);
        $this->assertSame(1000000, $result->amount->net);
        $this->assertSame('USD', $result->amount->currency);
        $this->assertSame(2, $result->breakdown['version']);
        $this->assertSame('net', $result->breakdown['salarySemantics']);
        $this->assertSame(1149425, $result->breakdown['lines'][0]['amount']);
    }

    public function testReturnsNullForMalformedSnapshot(): void
    {
        $result = (new PayrollSnapshotRecalculator())->recalculate(
            ['version' => 1, 'legacy' => false, 'salary' => []],
            $this->config(),
            new PayrollYearToDate(),
            null,
        );

        $this->assertNull($result);
    }

    /**
     * @return array<string, mixed>
     */
    private function oldRegularBreakdown(): array
    {
        return [
            'version' => 1,
            'legacy' => false,
            'employee' => ['currency' => 'RUB'],
            'salarySource' => ['type' => 'employee.salary', 'baseMonthlyKopecks' => 15000000, 'contracts' => []],
            'districtCoefficient' => ['bps' => 10000, 'source' => 'policy', 'adjustedMonthlyKopecks' => 15000000],
            'salary' => [
                'baseMonthlyKopecks' => 15000000,
                'adjustedMonthlyKopecks' => 15000000,
                'proratedKopecks' => 15000000,
                'totalWorkingDays' => 28,
                'workedWorkingDays' => 28,
            ],
            'days' => ['workedWorkingDays' => 28, 'totalWorkingDaysInMonth' => 28],
            'adjustments' => [],
            'lines' => [
                ['code' => 'salary', 'title' => 'Оклад по производственному календарю', 'amount' => 15000000],
            ],
            'bases' => ['gross' => 15000000, 'taxableIncome' => 15000000, 'contributionBase' => 15000000],
            'ndfl' => ['taxResidency' => 'resident', 'monthlyDeductionKopecks' => 0],
            'contributions' => ['tariffRequestedCode' => 'default', 'tariffCode' => 'default'],
            'totals' => ['gross' => 15000000, 'ndfl' => 1950000, 'contributions' => 4500000, 'net' => 13050000],
            'warnings' => [],
        ];
    }

    private function config(): PayrollPolicyConfig
    {
        return PayrollPolicyConfig::fromArray([
            'ndflBrackets' => [
                ['upToKopecks' => 240000000, 'rateBps' => 1300],
                ['upToKopecks' => 500000000, 'rateBps' => 1500],
                ['upToKopecks' => null, 'rateBps' => 1800],
            ],
            'contributionBaseLimitKopecks' => 100000000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 0],
            ],
            'mrotKopecks' => 0,
            'districtCoefficientBps' => 10000,
        ]);
    }
}
