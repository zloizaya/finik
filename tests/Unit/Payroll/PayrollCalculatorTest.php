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

        $this->assertSame(1149425, $result->amount->gross);
        $this->assertSame(149425, $result->amount->ndfl);
        $this->assertSame(344828, $result->amount->contributions);
        $this->assertSame(1000000, $result->amount->net);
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

        // Регрессия: оклад 150 000 ₽ на руки за декабрь — ровно один месячный
        // оклад, без умножения на месяцы с даты приёма (ранее видели 1 200 000 ₽).
        $this->assertSame(15000000, $result->amount->net);
        $this->assertSame(1, $result->amount->months);
        $this->assertSame(15000000, $result->breakdown['salarySource']['baseMonthlyKopecks']);
        $this->assertSame(10000, $result->breakdown['districtCoefficient']['bps']);
        $this->assertSame(15000000, $result->breakdown['salary']['adjustedMonthlyNetKopecks']);
        $this->assertSame($result->breakdown['days']['totalWorkingDaysInMonth'], $result->breakdown['days']['workedWorkingDays']);
        $this->assertSame('2026-12', $result->breakdown['period']['month']);
        $this->assertNotSame(120000000, $result->amount->net);
        $this->assertLessThan(20000000, $result->amount->gross);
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

    public function testHundredThousandSalaryNetStaysTakeHome(): void
    {
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(10000000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));

        // Обещанный оклад 100 000 ₽ остаётся суммой на руки:
        // гросс 114 942,53, НДФЛ 14 942,53, взносы 34 482,76.
        $this->assertSame(11494253, $result->amount->gross);
        $this->assertSame(1494253, $result->amount->ndfl);
        $this->assertSame(3448276, $result->amount->contributions);
        $this->assertSame(10000000, $result->amount->net);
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
        $this->assertSame(306514, $result->amount->gross);
        $this->assertSame(39847, $result->amount->ndfl);
        $this->assertSame(91954, $result->amount->contributions);
        $this->assertSame(266667, $result->amount->net);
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
        $this->assertSame(383141, $terminatedResult->amount->gross);
        $this->assertSame(49808, $terminatedResult->amount->ndfl);
        $this->assertSame(114942, $terminatedResult->amount->contributions);
        $this->assertSame(333333, $terminatedResult->amount->net);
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
        $this->assertSame(459770, $result->amount->gross);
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
        $this->assertSame(957854, $result->amount->gross);
        $this->assertCount(1, $result->breakdown['absences']);
        $this->assertSame('vacation', $result->breakdown['absences'][0]['typeCode']);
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

        // Месяц 1: гросс 2 329 412 → 130 000 + 1 329 412×15% = 329 412.
        $first = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(2000000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));
        $this->assertSame(329412, $first->amount->ndfl);
        $this->assertSame(2329412, $first->amount->gross);
        $this->assertSame(2000000, $first->amount->net);

        // Месяц 2: YTD 4 682 353 → 130 000 + 3 682 353×15% = 682 353;
        // минус удержанное 329 412 = 352 941.
        $second = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(2000000),
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
            priorYtd: new PayrollYearToDate(2329412, 329412, 2329412, 698824),
        ));
        $this->assertSame(352941, $second->amount->ndfl);
        $this->assertSame(2352941, $second->amount->gross);
        $this->assertSame(2000000, $second->amount->net);
        $this->assertSame(4682353, $second->breakdown['ndfl']['cumulativeTaxableBase']);
        $this->assertSame(329412, $second->breakdown['ndfl']['priorWithheld']);

        // Ежемесячный вычет 100 000: облагаемая база месяца 2 235 294,
        // YTD 4 564 706 → 130 000 + 3 564 706×15% = 664 706; минус 329 412 = 335 294.
        $withDeduction = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(2000000),
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1, monthlyNdflDeduction: 100000),
            priorYtd: new PayrollYearToDate(2329412, 329412, 2329412, 698824),
        ));
        $this->assertSame(335294, $withDeduction->amount->ndfl);
        $this->assertSame(2335294, $withDeduction->amount->gross);
        $this->assertSame(2000000, $withDeduction->amount->net);
        $this->assertSame(2235294, $withDeduction->breakdown['ndfl']['monthlyTaxableIncome']);
        $this->assertSame(4564706, $withDeduction->breakdown['ndfl']['cumulativeTaxableBase']);
        $this->assertSame(329412, $withDeduction->breakdown['ndfl']['priorWithheld']);

        // Half-up: 1 000 005 × 13 % = 130 000,65 → 130 001.
        $rounded = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(1000005),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $this->policy(),
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
        ));
        $this->assertSame(1149431, $rounded->amount->gross);
        $this->assertSame(149426, $rounded->amount->ndfl);
        $this->assertSame(344829, $rounded->amount->contributions);
        $this->assertSame(1000005, $rounded->amount->net);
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

        // База YTD 800 000 + текущие 919 540 = 1 719 540:
        // в пределах лимита 1 000 000×30% = 300 000, сверх 719 540×15.1% = 108 651;
        // итого 408 651, ранее начислено 240 000 → к начислению 168 651.
        $result = $this->calculator()->calculate(new PayrollCalculationInput(
            $this->employee(800000),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
            $policy,
            $this->allWorkingCalendar(2026),
            new EmployeePayrollProfile(1),
            priorYtd: new PayrollYearToDate(800000, 104000, 800000, 240000),
        ));
        $this->assertSame(168651, $result->amount->contributions);
        $this->assertSame(919540, $result->amount->gross);
        $this->assertSame(119540, $result->amount->ndfl);
        $this->assertSame(800000, $result->amount->net);
        $this->assertSame(1000000, $result->breakdown['contributions']['withinLimitBase']);
        $this->assertSame(719540, $result->breakdown['contributions']['aboveLimitBase']);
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
        $this->assertSame(919540, $reduced->amount->gross);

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
        $this->assertSame(275862, $unknown->amount->contributions);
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

        // Оклад 1 000 000 на руки × 1.15 = 1 150 000 на руки → гросс 1 321 839;
        // + премия 200 000 − удержание 50 000 = 1 471 839.
        $this->assertSame(1471839, $result->amount->gross);
        $this->assertSame(1321839, $result->breakdown['salary']['adjustedMonthlyGrossKopecks']);
        $this->assertSame(1150000, $result->breakdown['salary']['adjustedMonthlyNetKopecks']);
        $this->assertSame(1521839, $result->breakdown['bases']['taxableIncome']);
        $this->assertSame(1521839, $result->breakdown['bases']['contributionBase']);
        $this->assertSame(197839, $result->amount->ndfl);
        $this->assertSame(456552, $result->amount->contributions);
        $this->assertSame(1274000, $result->amount->net);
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

        $this->assertSame(1149425, $result->amount->gross);
        $this->assertSame(1000000, $result->amount->net);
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

        $this->assertSame(1149425, $result->amount->gross);
        $this->assertSame(149425, $result->amount->ndfl);
        $this->assertSame(344828, $result->amount->contributions);
        $this->assertSame(1000000, $result->amount->net);
        $this->assertSame('USD', $result->amount->currency);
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

    private function employee(int $salary, string $hireDate = '2025-01-01', string $ndflPayer = 'company'): Employee
    {
        return new Employee(
            fullName: 'Тестов Сотрудник',
            position: 'Специалист',
            hireDate: new DateTimeImmutable($hireDate),
            salary: $salary,
            ndflPayer: $ndflPayer,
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
