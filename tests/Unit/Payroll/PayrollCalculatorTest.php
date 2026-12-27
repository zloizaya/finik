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

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Entity\PayrollAdjustment;
use App\Module\Payroll\Domain\Entity\PayrollPolicy;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Exception\PayrollEmployeeNotWorkingException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\ProductionCalendarMissingException;
use App\Module\Payroll\Domain\Service\PayrollCalculator;
use App\Module\Payroll\Domain\ValueObject\PayrollAbsenceInterval;
use App\Module\Payroll\Domain\ValueObject\PayrollAmount;
use App\Module\Payroll\Domain\ValueObject\PayrollCalculationInput;
use App\Module\Payroll\Domain\ValueObject\PayrollDealKpiDeal;
use App\Module\Payroll\Domain\ValueObject\PayrollContractInfo;
use App\Module\Payroll\Domain\ValueObject\PayrollYearToDate;
use App\Module\Payroll\Domain\ValueObject\ProductionCalendar;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class PayrollCalculatorTest extends Unit
{
    public function testCalculatesFullMonthStatutoryAmounts(): void
    {
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));

        $this->assertSame(1000000, $result->amount->gross);
        $this->assertSame(130000, $result->amount->ndfl);
        $this->assertSame(300000, $result->amount->contributions);
        $this->assertSame(870000, $result->amount->net);
        $this->assertSame('gross', $result->breakdown['salarySemantics']);
        $this->assertSame('RUB', $result->amount->currency);
        $this->assertSame(28, $result->breakdown['days']['totalWorkingDaysInMonth']);
        $this->assertSame(28, $result->breakdown['days']['workedWorkingDays']);
        $this->assertSame('employee.salary', $result->breakdown['salarySource']['type']);
        $this->assertSame(77, $result->policyId);
    }

    public function testSelfPaidNdflKeepsFullSalaryAndContributions(): void
    {
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(15000000, ndflPayer: 'employee'),
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-31'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));

        $this->assertSame(15000000, $result->amount->gross);
        $this->assertSame(0, $result->amount->ndfl);
        $this->assertSame(4500000, $result->amount->contributions);
        $this->assertSame(15000000, $result->amount->net);
        $this->assertSame('employee', $result->breakdown['ndflPayer']);
        $this->assertContains('ndfl_paid_by_employee', $result->breakdown['warnings']);
    }

    public function testSalary150kHiredNov2026DecemberAccruesOnceWithoutMultiplier(): void
    {
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(15000000, hireDate: '2026-11-01'),
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-31'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));

        // Регрессия: оклад 150 000 ₽ (gross) за декабрь — ровно один месячный
        // оклад, без умножения на месяцы с даты приёма (ранее видели 1 200 000 ₽).
        $this->assertSame(15000000, $result->amount->gross);
        $this->assertSame(1950000, $result->amount->ndfl);
        $this->assertSame(13050000, $result->amount->net);
        $this->assertSame(1, $result->amount->months);
        $this->assertSame(15000000, $result->breakdown['salarySource']['baseMonthlyKopecks']);
        $this->assertSame(10000, $result->breakdown['districtCoefficient']['bps']);
        $this->assertSame(15000000, $result->breakdown['salary']['adjustedMonthlyGrossKopecks']);
        $this->assertSame($result->breakdown['days']['totalWorkingDaysInMonth'], $result->breakdown['days']['workedWorkingDays']);
        $this->assertSame('2026-12', $result->breakdown['period']['month']);
        $this->assertNotSame(120000000, $result->amount->net);
    }

    public function testHireAfterDecemberPeriodIsRejectedAsNotWorking(): void
    {
        $this->expectException(PayrollEmployeeNotWorkingException::class);
        $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(15000000, hireDate: '2027-01-01'),
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-31'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));
    }

    public function testHundredThousandSalaryIsGrossBeforeNdfl(): void
    {
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(10000000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));

        // Оклад 100 000 ₽ — сумма до удержания НДФЛ:
        // НДФЛ 13 000, взносы 30 000, на руки 87 000.
        $this->assertSame(10000000, $result->amount->gross);
        $this->assertSame(1300000, $result->amount->ndfl);
        $this->assertSame(3000000, $result->amount->contributions);
        $this->assertSame(8700000, $result->amount->net);
    }

    public function testProratesPartialHireAndTerminationByWorkingDays(): void
    {
        $employee = $this->employee(500000, hireDate: '2026-06-15');
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $employee,
            new DateTimeImmutable('2026-06-01'),
            new DateTimeImmutable('2026-06-30'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));

        // 15..30 июня = 16 рабочих дней из 30 (календарь all-working для теста)
        $this->assertSame(266667, $result->amount->gross);
        $this->assertSame(34667, $result->amount->ndfl);
        $this->assertSame(80000, $result->amount->contributions);
        $this->assertSame(232000, $result->amount->net);
        $this->assertSame(16, $result->breakdown['days']['workedWorkingDays']);

        $terminated = $this->employee(1000000, hireDate: '2025-01-01');
        $terminated->terminate(new DateTimeImmutable('2026-06-10'));
        $terminatedResult = $this->calculator()->calculate(new PayrollCalculationInput(
            $terminated,
            new DateTimeImmutable('2026-06-01'),
            new DateTimeImmutable('2026-06-30'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));

        // 1..10 июня = 10 рабочих дней из 30
        $this->assertSame(333333, $terminatedResult->amount->gross);
        $this->assertSame(43333, $terminatedResult->amount->ndfl);
        $this->assertSame(100000, $terminatedResult->amount->contributions);
        $this->assertSame(290000, $terminatedResult->amount->net);
        $this->assertSame(10, $terminatedResult->breakdown['days']['workedWorkingDays']);

        $this->expectException(PayrollEmployeeNotWorkingException::class);
        $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000, hireDate: '2026-07-01'),
            new DateTimeImmutable('2026-06-01'),
            new DateTimeImmutable('2026-06-30'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));
    }

    public function testRespectsWeekendsAndHolidaysInProductionCalendar(): void
    {
        // Февраль 2026: 20 будней, 23 февраля — праздник (выходной) => 19 рабочих дней.
        // Приём 23.02: остаются 24,25,26,27 (4 рабочих дня).
        $calendar = $this->calendar(2026, static function (DateTimeImmutable $date): bool {
            $day = (int) $date->format('N');
            if ($day > 5) {
                return false;
            }
            return $date->format('Y-m-d') !== '2026-02-23';
        });

        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1900000, hireDate: '2026-02-23'),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $calendar,
            new EmployeePayrollProfile(1),
        ));

        $this->assertSame(19, $result->breakdown['days']['totalWorkingDaysInMonth']);
        $this->assertSame(4, $result->breakdown['days']['workedWorkingDays']);
        $this->assertSame(400000, $result->amount->gross);
    }

    public function testDeductsAbsenceWorkingDays(): void
    {
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000),
            new DateTimeImmutable('2026-06-01'),
            new DateTimeImmutable('2026-06-30'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
            absences: [new PayrollAbsenceInterval(
                new DateTimeImmutable('2026-06-10'),
                new DateTimeImmutable('2026-06-14'),
                'vacation',
                'Отпуск',
            )],
        ));

        $this->assertSame(5, $result->breakdown['days']['absentWorkingDays']);
        $this->assertSame(25, $result->breakdown['days']['workedWorkingDays']);
        $this->assertSame(833333, $result->amount->gross);
        $this->assertCount(1, $result->breakdown['absences']);
        $this->assertSame('vacation', $result->breakdown['absences'][0]['typeCode']);
    }

    public function testIgnoreAbsencesKeepsFullSalary(): void
    {
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000),
            new DateTimeImmutable('2026-06-01'),
            new DateTimeImmutable('2026-06-30'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
            absences: [new PayrollAbsenceInterval(
                new DateTimeImmutable('2026-06-10'),
                new DateTimeImmutable('2026-06-14'),
                'vacation',
                'Отпуск',
            )],
            considerAbsences: false,
        ));

        $this->assertSame('ignore', $result->breakdown['absenceAccounting']);
        $this->assertSame(5, $result->breakdown['days']['absentWorkingDays']);
        $this->assertSame(30, $result->breakdown['days']['workedWorkingDays']);
        $this->assertSame(1000000, $result->amount->gross);
        $this->assertCount(1, $result->breakdown['absences']);
    }

    public function testProgressiveNdflUsesYtdBaseAndPriorWithheld(): void
    {
        $policy = $this->policy([
            'ndflBrackets' => [
                ['upToKopecks' => 1000000, 'rateBps' => 1300],
                ['upToKopecks' => null, 'rateBps' => 1500],
            ],
            'contributionBaseLimitKopecks' => 100000000,
        ]);

        // Месяц 1: гросс 2 000 000 → 1 000 000×13% + 1 000 000×15% = 280 000.
        $first = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(2000000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));
        $this->assertSame(280000, $first->amount->ndfl);
        $this->assertSame(2000000, $first->amount->gross);
        $this->assertSame(1720000, $first->amount->net);

        // Месяц 2: YTD 4 000 000 → 130 000 + 3 000 000×15% = 580 000;
        // минус удержанное 280 000 = 300 000.
        $second = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(2000000),
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
            priorYtd: new PayrollYearToDate(2000000, 280000, 2000000, 600000),
        ));
        $this->assertSame(300000, $second->amount->ndfl);
        $this->assertSame(2000000, $second->amount->gross);
        $this->assertSame(1700000, $second->amount->net);
        $this->assertSame(4000000, $second->breakdown['ndfl']['cumulativeTaxableBase']);
        $this->assertSame(280000, $second->breakdown['ndfl']['priorWithheld']);

        // Ежемесячный вычет 100 000: облагаемая база месяца 1 900 000,
        // YTD 3 900 000 → 130 000 + 2 900 000×15% = 565 000; минус 280 000 = 285 000.
        $withDeduction = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(2000000),
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1, monthlyNdflDeduction: 100000),
            priorYtd: new PayrollYearToDate(2000000, 280000, 2000000, 600000),
        ));
        $this->assertSame(285000, $withDeduction->amount->ndfl);
        $this->assertSame(2000000, $withDeduction->amount->gross);
        $this->assertSame(1715000, $withDeduction->amount->net);
        $this->assertSame(1900000, $withDeduction->breakdown['ndfl']['monthlyTaxableIncome']);
        $this->assertSame(3900000, $withDeduction->breakdown['ndfl']['cumulativeTaxableBase']);
        $this->assertSame(280000, $withDeduction->breakdown['ndfl']['priorWithheld']);

        // Half-up: 1 000 005 × 13 % = 130 000,65 → 130 001; взносы 300 001,5 → 300 002.
        $rounded = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000005),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));
        $this->assertSame(1000005, $rounded->amount->gross);
        $this->assertSame(130001, $rounded->amount->ndfl);
        $this->assertSame(300002, $rounded->amount->contributions);
        $this->assertSame(870004, $rounded->amount->net);
    }

    public function testContributionsUseBaseLimitAndTariffCode(): void
    {
        $policy = $this->policy([
            'contributionBaseLimitKopecks' => 1000000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510],
                ['code' => 'reduced', 'withinLimitBps' => 1500, 'aboveLimitBps' => 0],
            ],
        ]);

        // База YTD 800 000 + текущие 800 000 = 1 600 000:
        // в пределах лимита 1 000 000×30% = 300 000, сверх 600 000×15.1% = 90 600;
        // итого 390 600, ранее начислено 240 000 → к начислению 150 600.
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(800000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
            priorYtd: new PayrollYearToDate(800000, 104000, 800000, 240000),
        ));
        $this->assertSame(150600, $result->amount->contributions);
        $this->assertSame(800000, $result->amount->gross);
        $this->assertSame(104000, $result->amount->ndfl);
        $this->assertSame(696000, $result->amount->net);
        $this->assertSame(1000000, $result->breakdown['contributions']['withinLimitBase']);
        $this->assertSame(600000, $result->breakdown['contributions']['aboveLimitBase']);
        $this->assertSame('default', $result->breakdown['contributions']['tariffCode']);

        $reduced = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(800000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1, contributionTariffCode: 'reduced'),
            priorYtd: new PayrollYearToDate(800000, 104000, 800000, 120000),
        ));
        $this->assertSame(30000, $reduced->amount->contributions);
        $this->assertSame(800000, $reduced->amount->gross);

        $unknown = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(800000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1, contributionTariffCode: 'missing'),
        ));
        $this->assertContains('unknown_contribution_tariff_code:missing', $unknown->warnings);
        $this->assertSame('default', $unknown->breakdown['contributions']['tariffCode']);
        $this->assertSame(240000, $unknown->amount->contributions);
    }

    public function testDealKpiIncludedInGrossNdflAndContributionsAndRoundedOnce(): void
    {
        $profile = new EmployeePayrollProfile(1, dealKpiRateBps: 500);
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000, userId: 42),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            $profile,
            dealKpiDeals: [
                new PayrollDealKpiDeal(1, 'Сделка 1', 100000, 'RUB', 100000, new DateTimeImmutable('2026-02-10')),
            ],
        ));

        $this->assertSame(5000, $result->breakdown['bases']['dealKpi']);
        $this->assertSame(1005000, $result->amount->gross);
        $this->assertSame(130650, $result->amount->ndfl);
        $this->assertSame(301500, $result->amount->contributions);
        $this->assertSame(874350, $result->amount->net);
        $this->assertSame(500, $result->breakdown['dealKpi']['rateBps']);
        $this->assertSame(42, $result->breakdown['dealKpi']['userId']);
        $this->assertSame(1, $result->breakdown['dealKpi']['dealsCount']);
        $this->assertSame(100000, $result->breakdown['dealKpi']['dealsTotalKopecks']);
        $this->assertSame(5000, $result->breakdown['dealKpi']['amountKopecks']);
        $codes = array_column($result->breakdown['lines'], 'code');
        $this->assertContains('deal_kpi', $codes);

        $rounded = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000, userId: 42),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            $profile,
            dealKpiDeals: [
                new PayrollDealKpiDeal(2, 'Сделка 2', 111, 'RUB', 111, new DateTimeImmutable('2026-02-11')),
                new PayrollDealKpiDeal(3, 'Сделка 3', 111, 'RUB', 111, new DateTimeImmutable('2026-02-12')),
            ],
        ));
        // 5% от суммы 222 = 11.1 → 11 копеек (округление один раз, не 6+6=12).
        $this->assertSame(11, $rounded->breakdown['dealKpi']['amountKopecks']);
    }

    public function testDealKpiUnavailableAndNoUserLinkWarnings(): void
    {
        $profile = new EmployeePayrollProfile(1, dealKpiRateBps: 500);
        $noLink = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            $profile,
            dealKpiNoUserLink: true,
        ));
        $this->assertSame(0, $noLink->breakdown['bases']['dealKpi']);
        $this->assertSame(1000000, $noLink->amount->gross);
        $this->assertContains('deal_kpi_no_user_link', $noLink->warnings);
        $this->assertTrue($noLink->breakdown['dealKpi']['noUserLink']);

        $unavailable = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            $profile,
            dealKpiUnavailable: true,
        ));
        $this->assertSame(0, $unavailable->breakdown['bases']['dealKpi']);
        $this->assertSame(1000000, $unavailable->amount->gross);
        $this->assertContains('deal_kpi_unavailable', $unavailable->warnings);
        $this->assertTrue($unavailable->breakdown['dealKpi']['unavailable']);

        $missingRate = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000, userId: 42),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            $profile,
            dealKpiDeals: [
                new PayrollDealKpiDeal(4, 'Валютная сделка', 1000, 'USD', null, new DateTimeImmutable('2026-02-10')),
            ],
            dealKpiWarnings: ['deal_kpi_missing_currency_rate:4:USD'],
        ));
        $this->assertSame(0, $missingRate->breakdown['bases']['dealKpi']);
        $this->assertContains('deal_kpi_missing_currency_rate:4:USD', $missingRate->warnings);
    }

    public function testDistrictCoefficientAndAdjustmentsFlags(): void
    {
        $profile = new EmployeePayrollProfile(1, districtCoefficientBps: 11500);
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            $profile,
            adjustments: [
                new PayrollAdjustment(1, new DateTimeImmutable('2026-02-10'), 'bonus', 200000, true, true),
                new PayrollAdjustment(1, new DateTimeImmutable('2026-02-15'), 'deduction', 50000, false, false),
            ],
        ));

        // Оклад 1 000 000 (gross) × 1.15 = 1 150 000;
        // + премия 200 000 − удержание 50 000 = 1 300 000.
        $this->assertSame(1300000, $result->amount->gross);
        $this->assertSame(1150000, $result->breakdown['salary']['adjustedMonthlyGrossKopecks']);
        $this->assertSame(1150000, $result->breakdown['salary']['adjustedMonthlyNetKopecks']);
        $this->assertSame(1350000, $result->breakdown['bases']['taxableIncome']);
        $this->assertSame(1350000, $result->breakdown['bases']['contributionBase']);
        $this->assertSame(175500, $result->amount->ndfl);
        $this->assertSame(405000, $result->amount->contributions);
        $this->assertSame(1124500, $result->amount->net);
        $this->assertCount(3, $result->breakdown['lines']);
        $this->assertCount(2, $result->breakdown['adjustments']);
    }

    public function testSalarySourceSumsActiveContracts(): void
    {
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(999999),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
            contracts: [
                new PayrollContractInfo('ТД-1', 'main', 600000, new DateTimeImmutable('2025-01-01'), null),
                new PayrollContractInfo('ТД-2', 'part_time', 400000, new DateTimeImmutable('2025-01-01'), null),
            ],
        ));

        $this->assertSame(1000000, $result->amount->gross);
        $this->assertSame(130000, $result->amount->ndfl);
        $this->assertSame(300000, $result->amount->contributions);
        $this->assertSame(870000, $result->amount->net);
        $this->assertSame('contract', $result->breakdown['salarySource']['type']);
        $this->assertCount(2, $result->breakdown['salarySource']['contracts']);
    }

    public function testMissingPolicyReportsClearErrorCode(): void
    {
        try {
            $this->calculator()->calculate(new PayrollCalculationInput(
                $this->employee(1000000),
                new DateTimeImmutable('2026-02-01'),
                new DateTimeImmutable('2026-02-28'),
                null,
                $this->allWorkingCalendar(2026),
                new EmployeePayrollProfile(1),
            ));
            $this->fail('Expected PayrollPolicyMissingException.');
        } catch (PayrollPolicyMissingException $exception) {
            $this->assertSame(['code' => 'payroll_policy_missing', 'date' => '2026-02-28'], $exception->toErrorData());
        }
    }

    public function testMissingCalendarReportsClearErrorCode(): void
    {
        try {
            $this->calculator()->calculate(new PayrollCalculationInput(
                $this->employee(1000000),
                new DateTimeImmutable('2026-02-01'),
                new DateTimeImmutable('2026-02-28'),
                $this->policy(),
                null,
                new EmployeePayrollProfile(1),
            ));
            $this->fail('Expected ProductionCalendarMissingException.');
        } catch (ProductionCalendarMissingException $exception) {
            $this->assertSame(
                ['code' => 'production_calendar_missing', 'year' => 2026],
                $exception->toErrorData(),
            );
        }
    }

    public function testMissingCalendarDayAndWrongYearAreRejected(): void
    {
        // Календарь только на 2025 год для периода 2026 → ошибка года.
        $wrongYear = ProductionCalendar::fromDays(2025, $this->allWorkingDays(2025));
        try {
            $this->calculator()->calculate(new PayrollCalculationInput(
                $this->employee(1000000),
                new DateTimeImmutable('2026-02-01'),
                new DateTimeImmutable('2026-02-28'),
                $this->policy(),
                $wrongYear,
                new EmployeePayrollProfile(1),
            ));
            $this->fail('Expected ProductionCalendarMissingException.');
        } catch (ProductionCalendarMissingException $exception) {
            $this->assertSame(['code' => 'production_calendar_missing', 'year' => 2026], $exception->toErrorData());
        }

        // В календаре отсутствует день периода → ошибка с датой.
        $days = array_values(array_filter(
            $this->allWorkingDays(2026),
            static fn(ProductionCalendarDay $day): bool => $day->getDate()->format('Y-m-d') !== '2026-02-15',
        ));
        $calendar = ProductionCalendar::fromDays(2026, $days);
        try {
            $this->calculator()->calculate(new PayrollCalculationInput(
                $this->employee(1000000),
                new DateTimeImmutable('2026-02-01'),
                new DateTimeImmutable('2026-02-28'),
                $this->policy(),
                $calendar,
                new EmployeePayrollProfile(1),
            ));
            $this->fail('Expected ProductionCalendarMissingException.');
        } catch (ProductionCalendarMissingException $exception) {
            $this->assertSame(
                ['code' => 'production_calendar_missing', 'date' => '2026-02-15'],
                $exception->toErrorData(),
            );
        }
    }

    public function testLegacyNonRubPathPreservesFlatRatesWithWarning(): void
    {
        $employee = new Employee(
            fullName: 'Валютный Сотрудник',
            position: 'Специалист',
            hireDate: new DateTimeImmutable('2025-01-01'),
            salary: 1000000,
            currency: 'USD',
        );

        $result = $this->calculator()->calculateLegacyNonRub(
            $employee,
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
        );

        $this->assertSame(1000000, $result->amount->gross);
        $this->assertSame(130000, $result->amount->ndfl);
        $this->assertSame(300000, $result->amount->contributions);
        $this->assertSame(870000, $result->amount->net);
        $this->assertSame('USD', $result->amount->currency);
        $this->assertSame('gross', $result->breakdown['salarySemantics']);
        $this->assertTrue($result->breakdown['legacy']);
        $this->assertNotEmpty($result->warnings);
    }

    public function testAmountRejectsInconsistentNet(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PayrollAmount(100000, 13000, 30000, 99999, 'RUB', 1);
    }

    private function calculator(): PayrollCalculator
    {
        return new PayrollCalculator();
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function policy(array $overrides = []): PayrollPolicy
    {
        $config = array_merge([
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
        ], $overrides);

        $policy = new PayrollPolicy(
            'Тестовая политика',
            new DateTimeImmutable('2026-01-01'),
            $config,
        );
        (new ReflectionProperty(PayrollPolicy::class, 'id'))->setValue($policy, 77);

        return $policy;
    }

    private function employee(int $salary, string $hireDate = '2025-01-01', string $ndflPayer = 'company', ?int $userId = null): Employee
    {
        return new Employee(
            fullName: 'Тестов Сотрудник',
            position: 'Специалист',
            hireDate: new DateTimeImmutable($hireDate),
            salary: $salary,
            ndflPayer: $ndflPayer,
            userId: $userId,
        );
    }

    /**
     * @return list<ProductionCalendarDay>
     */
    private function allWorkingDays(int $year): array
    {
        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $days[] = new ProductionCalendarDay($cursor, true);
            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }

    private function allWorkingCalendar(int $year): ProductionCalendar
    {
        return ProductionCalendar::fromDays($year, $this->allWorkingDays($year));
    }

    /**
     * @param callable(DateTimeImmutable): bool $isWorking
     */
    private function calendar(int $year, callable $isWorking): ProductionCalendar
    {
        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $days[] = new ProductionCalendarDay($cursor, $isWorking($cursor));
            $cursor = $cursor->modify('+1 day');
        }

        return ProductionCalendar::fromDays($year, $days);
    }
}
