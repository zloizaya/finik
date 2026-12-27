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
use App\Module\Payroll\Domain\Entity\PayrollPolicy;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Enum\SickLeaveCause;
use App\Module\Payroll\Domain\Service\PayrollCalculator;
use App\Module\Payroll\Domain\Service\SickLeaveCalculator;
use App\Module\Payroll\Domain\ValueObject\PayrollAbsenceInterval;
use App\Module\Payroll\Domain\ValueObject\PayrollCalculationInput;
use App\Module\Payroll\Domain\ValueObject\PayrollSickLeave;
use App\Module\Payroll\Domain\ValueObject\ProductionCalendar;
use App\Module\Payroll\Domain\ValueObject\SickLeaveCalculationInput;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class SickLeaveCalculatorTest extends Unit
{
    private const REF_YEAR_1 = 2024;
    private const REF_YEAR_2 = 2025;

    public function testAveragesTwoYearsAppliesLimitsRateAndContributions(): void
    {
        $policy = $this->policy([
            'sickLeaveBaseLimits' => [
                ['year' => 2024, 'limitKopecks' => 50000000],
                ['year' => 2025, 'limitKopecks' => 50000000],
            ],
        ]);
        $result = (new SickLeaveCalculator())->calculate($this->input(
            policy: $policy,
            startDate: '2026-03-01',
            endDate: '2026-03-10',
            experienceMonths: 24,
            earningsYear1: 60000000,
            earningsYear2: 60000000,
        ));

        // 2 × 50 000 000 / 730 = 136 986,30 → 136 986; 60 % = 82 192 в день.
        $this->assertSame(82192, $result->breakdown['daily']['benefitKopecks']);
        $this->assertSame(246576, $result->employerAmount);
        $this->assertSame(575344, $result->sfrAmount);
        $this->assertSame(821920, $result->grossAmount());
        // НДФЛ 13 % с каждой части: 32 055 + 74 795.
        $this->assertSame(32055, $result->ndflEmployer);
        $this->assertSame(74795, $result->ndflSfr);
        $this->assertSame(106850, $result->ndfl);
        // Взносы 30 % только на долю работодателя.
        $this->assertSame(73973, $result->contributions);
        $this->assertSame(214521, $result->netAmount);
        $this->assertSame(500549, $result->netSfrAmount);
        $this->assertSame(715070, $result->totalNetAmount());
        $this->assertSame(3, $result->breakdown['days']['employerDays']);
        $this->assertSame(7, $result->breakdown['days']['sfrDays']);
        $this->assertSame(50000000, $result->breakdown['reference']['year1']['cappedEarningsKopecks']);
        $this->assertContains('reference_year_2024_limit_applied', $result->warnings);
        $this->assertContains('reference_year_2025_limit_applied', $result->warnings);
        $this->assertCount(10, $result->breakdown['dailyDetail']);
    }

    public function testComparesAverageDailyEarningsWithMrotFloor(): void
    {
        $policy = $this->policy(['mrotKopecks' => 2709300]);
        $result = (new SickLeaveCalculator())->calculate($this->input(
            policy: $policy,
            startDate: '2026-03-01',
            endDate: '2026-03-04',
            experienceMonths: 100,
            earningsYear1: 0,
            earningsYear2: 0,
        ));

        // 2 709 300 × 24 / 730 = 89 073,15 → 89 073.
        $this->assertSame(89073, $result->breakdown['daily']['benefitKopecks']);
        $this->assertTrue($result->breakdown['mrot']['applied']);
        $this->assertSame('policy', $result->breakdown['mrot']['source']);
        $this->assertContains('mrot_daily_floor_applied', $result->warnings);
        $this->assertSame(267219, $result->employerAmount);
        $this->assertSame(89073, $result->sfrAmount);
    }

    public function testUsesRegionalMrotFromProfileWhenPresent(): void
    {
        $profile = new EmployeePayrollProfile(1, 'resident', 120, null, 'default', 0, 3650000);
        $result = (new SickLeaveCalculator())->calculate($this->input(
            policy: $this->policy(['mrotKopecks' => 1000000]),
            profile: $profile,
            startDate: '2026-03-01',
            endDate: '2026-03-01',
            experienceMonths: 120,
            earningsYear1: 0,
            earningsYear2: 0,
        ));

        // 3 650 000 × 24 / 730 = 120 000 в день.
        $this->assertSame(120000, $result->breakdown['daily']['benefitKopecks']);
        $this->assertSame('profile', $result->breakdown['mrot']['source']);
        $this->assertSame(3650000, $result->breakdown['mrot']['monthlyKopecks']);
    }

    public function testExperienceThresholds60And80And100Percent(): void
    {
        $policy = $this->policy();
        $cases = [
            59 => 60000,
            60 => 80000,
            95 => 80000,
            96 => 100000,
        ];

        foreach ($cases as $months => $expectedDaily) {
            $result = (new SickLeaveCalculator())->calculate($this->input(
                policy: $policy,
                startDate: '2026-05-01',
                endDate: '2026-05-01',
                experienceMonths: $months,
                earningsYear1: 36500000,
                earningsYear2: 36500000,
            ));

            $this->assertSame($expectedDaily, $result->breakdown['daily']['benefitKopecks'], 'months=' . $months);
            $this->assertSame('experience', $result->breakdown['experience']['rateSource']);
        }
    }

    public function testCauseRulesAndConfigurableCauseRate(): void
    {
        $base = [
            'startDate' => '2026-05-01',
            'endDate' => '2026-05-01',
            'experienceMonths' => 1,
            'earningsYear1' => 36500000,
            'earningsYear2' => 36500000,
        ];

        $general = (new SickLeaveCalculator())->calculate($this->input(
            policy: $this->policy(),
            cause: SickLeaveCause::GENERAL_ILLNESS,
            startDate: $base['startDate'],
            endDate: $base['endDate'],
            experienceMonths: $base['experienceMonths'],
            earningsYear1: $base['earningsYear1'],
            earningsYear2: $base['earningsYear2'],
        ));
        $this->assertSame(60000, $general->breakdown['daily']['benefitKopecks']);

        $injury = (new SickLeaveCalculator())->calculate($this->input(
            policy: $this->policy(),
            cause: SickLeaveCause::WORK_INJURY,
            startDate: $base['startDate'],
            endDate: $base['endDate'],
            experienceMonths: $base['experienceMonths'],
            earningsYear1: $base['earningsYear1'],
            earningsYear2: $base['earningsYear2'],
        ));
        $this->assertSame(100000, $injury->breakdown['daily']['benefitKopecks']);
        $this->assertSame('cause', $injury->breakdown['experience']['rateSource']);
        $this->assertSame(10000, $injury->breakdown['experience']['rateBps']);

        $childcare = (new SickLeaveCalculator())->calculate($this->input(
            policy: $this->policy(),
            cause: SickLeaveCause::CHILDCARE,
            startDate: $base['startDate'],
            endDate: $base['endDate'],
            experienceMonths: $base['experienceMonths'],
            earningsYear1: $base['earningsYear1'],
            earningsYear2: $base['earningsYear2'],
        ));
        $this->assertSame(100000, $childcare->breakdown['daily']['benefitKopecks']);

        $custom = (new SickLeaveCalculator())->calculate($this->input(
            policy: $this->policy(['sickLeaveCauseRatesBps' => ['general_illness' => 5000]]),
            cause: SickLeaveCause::GENERAL_ILLNESS,
            startDate: $base['startDate'],
            endDate: $base['endDate'],
            experienceMonths: $base['experienceMonths'],
            earningsYear1: $base['earningsYear1'],
            earningsYear2: $base['earningsYear2'],
        ));
        $this->assertSame(50000, $custom->breakdown['daily']['benefitKopecks']);
    }

    public function testSplitsAcrossMonthBoundaryWithEmployerDaysAtStart(): void
    {
        $result = (new SickLeaveCalculator())->calculate($this->input(
            policy: $this->policy(),
            startDate: '2026-04-28',
            endDate: '2026-05-05',
            experienceMonths: 120,
            earningsYear1: 36500000,
            earningsYear2: 36500000,
        ));

        $this->assertSame(100000, $result->breakdown['daily']['benefitKopecks']);
        $this->assertCount(2, $result->breakdown['months']);
        $april = $result->breakdown['months'][0];
        $may = $result->breakdown['months'][1];
        $this->assertSame('2026-04', $april['month']);
        $this->assertSame(3, $april['employerDays']);
        $this->assertSame(0, $april['sfrDays']);
        $this->assertSame(300000, $april['employerAmount']);
        $this->assertSame('2026-05', $may['month']);
        $this->assertSame(0, $may['employerDays']);
        $this->assertSame(5, $may['sfrDays']);
        $this->assertSame(500000, $may['sfrAmount']);
        $this->assertSame(300000, $result->employerAmount);
        $this->assertSame(500000, $result->sfrAmount);
        $this->assertCount(8, $result->breakdown['dailyDetail']);
        $this->assertSame('employer', $result->breakdown['dailyDetail'][2]['payer']);
        $this->assertSame('sfr', $result->breakdown['dailyDetail'][3]['payer']);
    }

    public function testMonthlyReferenceLimitCapsTotalBenefitAndKeepsParts(): void
    {
        $result = (new SickLeaveCalculator())->calculate($this->input(
            policy: $this->policy(['sickLeaveMonthlyReferenceLimitKopecks' => 500000]),
            startDate: '2026-04-01',
            endDate: '2026-04-10',
            experienceMonths: 120,
            earningsYear1: 36500000,
            earningsYear2: 36500000,
        ));

        $month = $result->breakdown['months'][0];
        $this->assertTrue($month['limitApplied']);
        $this->assertSame(1000000, $month['rawTotalAmount']);
        $this->assertSame(150000, $month['employerAmount']);
        $this->assertSame(350000, $month['sfrAmount']);
        $this->assertSame(500000, $month['totalAmount']);
        $this->assertSame(150000, $result->employerAmount);
        $this->assertSame(350000, $result->sfrAmount);
        $this->assertContains('sick_leave_monthly_limit_applied:2026-04', $result->warnings);
        $this->assertSame(150000, $this->sumDailyDetail($result->breakdown['dailyDetail'], 'employer'));
        $this->assertSame(350000, $this->sumDailyDetail($result->breakdown['dailyDetail'], 'sfr'));
    }

    public function testContributionsUseOnlyEmployerPartWithinBaseLimit(): void
    {
        $policy = $this->policy([
            'contributionBaseLimitKopecks' => 500000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510],
            ],
        ]);
        $result = (new SickLeaveCalculator())->calculate($this->input(
            policy: $policy,
            startDate: '2026-04-01',
            endDate: '2026-04-10',
            experienceMonths: 120,
            earningsYear1: 36500000,
            earningsYear2: 36500000,
            priorContributionBaseYtd: 450000,
        ));

        // Доля работодателя 300 000; в пределах лимита 50 000×30 % = 15 000,
        // сверх лимита 250 000×15,1 % = 37 750; доля СФР в базу не входит.
        $this->assertSame(300000, $result->employerAmount);
        $this->assertSame(700000, $result->sfrAmount);
        $this->assertSame(52750, $result->contributions);
        $this->assertSame(50000, $result->breakdown['contributionsDetail']['withinLimitBase']);
        $this->assertSame(250000, $result->breakdown['contributionsDetail']['aboveLimitBase']);
        $this->assertSame(300000, $result->breakdown['contributionsDetail']['base']);
    }

    public function testManualOverridesAreMarkedAndUsed(): void
    {
        $result = (new SickLeaveCalculator())->calculate(new SickLeaveCalculationInput(
            $this->employee(1000000),
            new DateTimeImmutable('2026-03-02'),
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-01'),
            SickLeaveCause::OTHER,
            $this->policy(),
            new EmployeePayrollProfile(1, insuranceExperienceMonths: 12),
            self::REF_YEAR_1,
            self::REF_YEAR_2,
            36500000,
            36500000,
            true,
            true,
            120,
            certificateNumber: 'ЭЛН-1',
        ));

        $this->assertTrue($result->breakdown['reference']['year1']['manual']);
        $this->assertTrue($result->breakdown['reference']['year2']['manual']);
        $this->assertSame('manual', $result->breakdown['experience']['source']);
        $this->assertSame(120, $result->breakdown['experience']['months']);
        $this->assertSame(100000, $result->breakdown['daily']['benefitKopecks']);
        $this->assertSame('ЭЛН-1', $result->breakdown['certificateNumber']);
        $this->assertContains('manual_earnings_year_2024_used', $result->warnings);
        $this->assertContains('manual_earnings_year_2025_used', $result->warnings);
        $this->assertContains('manual_experience_override_used', $result->warnings);
    }

    public function testPayrollIntegrationIncludesEmployerPortionOnlyAndDeduplicatesAbsenceDays(): void
    {
        $policy = $this->policy();
        $employee = $this->employee(1000000);
        $calendar = $this->allWorkingCalendar(2026);
        $sickLeave = $this->payrollSickLeave();
        $absence = new PayrollAbsenceInterval(
            new DateTimeImmutable('2026-04-10'),
            new DateTimeImmutable('2026-04-19'),
            'sick_leave',
            'Больничный',
        );

        $withoutAbsence = (new PayrollCalculator())->calculate(new PayrollCalculationInput(
            $employee,
            new DateTimeImmutable('2026-04-01'),
            new DateTimeImmutable('2026-04-30'),
            $policy,
            $calendar,
            new EmployeePayrollProfile(1),
            sickLeaves: [$sickLeave],
        ));
        $withAbsence = (new PayrollCalculator())->calculate(new PayrollCalculationInput(
            $employee,
            new DateTimeImmutable('2026-04-01'),
            new DateTimeImmutable('2026-04-30'),
            $policy,
            $calendar,
            new EmployeePayrollProfile(1),
            absences: [$absence],
            sickLeaves: [$sickLeave],
        ));

        foreach ([$withoutAbsence, $withAbsence] as $result) {
            $this->assertSame(20, $result->breakdown['days']['workedWorkingDays']);
            $this->assertSame(10, $result->breakdown['days']['absentWorkingDays']);
            $this->assertSame(10, $result->breakdown['days']['sickLeaveWorkingDays']);
            // Оклад (гросс) 1 000 000 × 20/30 = 666 667;
            // доля работодателя 300 000; итого gross 966 667; СФР 700 000 информационно.
            $this->assertSame(666667, $result->breakdown['salary']['proratedKopecks']);
            $this->assertSame(966667, $result->amount->gross);
            $this->assertSame(125667, $result->amount->ndfl);
            $this->assertSame(290000, $result->amount->contributions);
            $this->assertSame(841000, $result->amount->net);
            $this->assertSame(700000, $result->breakdown['sfrInformational']['amount']);
            $this->assertFalse($result->breakdown['sfrInformational']['includedInGross']);
            $this->assertCount(1, $result->breakdown['sickLeaves']);
            $this->assertSame(300000, $result->breakdown['sickLeaves'][0]['employerAmount']);
            $this->assertSame(700000, $result->breakdown['sickLeaves'][0]['sfrAmount']);
            $this->assertSame(300000, $result->breakdown['bases']['sickLeaveEmployer']);
            $codes = array_column($result->breakdown['lines'], 'code');
            $this->assertContains('sick_leave_employer', $codes);
        }

        $this->assertSame(0, $withoutAbsence->breakdown['days']['sickLeaveDedupedWorkingDays']);
        $this->assertSame(10, $withAbsence->breakdown['days']['sickLeaveDedupedWorkingDays']);
    }

    private function input(
        PayrollPolicy $policy,
        string $startDate,
        string $endDate,
        int $experienceMonths = 24,
        int $earningsYear1 = 0,
        int $earningsYear2 = 0,
        SickLeaveCause $cause = SickLeaveCause::GENERAL_ILLNESS,
        ?EmployeePayrollProfile $profile = null,
        int $priorContributionBaseYtd = 0,
    ): SickLeaveCalculationInput {
        return new SickLeaveCalculationInput(
            $this->employee(1000000),
            new DateTimeImmutable($startDate),
            new DateTimeImmutable($startDate),
            new DateTimeImmutable($endDate),
            $cause,
            $policy,
            $profile ?? new EmployeePayrollProfile(1, insuranceExperienceMonths: $experienceMonths),
            self::REF_YEAR_1,
            self::REF_YEAR_2,
            $earningsYear1,
            $earningsYear2,
            false,
            false,
            null,
            $priorContributionBaseYtd,
            'ЭЛН-TEST',
        );
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function policy(array $overrides = []): PayrollPolicy
    {
        $config = array_merge([
            'ndflBrackets' => [
                ['upToKopecks' => 240000000, 'rateBps' => 1300],
                ['upToKopecks' => null, 'rateBps' => 1500],
            ],
            'contributionBaseLimitKopecks' => 100000000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510],
            ],
            'mrotKopecks' => 0,
            'districtCoefficientBps' => 10000,
            'nonResidentNdflBps' => 3000,
        ], $overrides);

        $policy = new PayrollPolicy(
            'Тестовая политика',
            new DateTimeImmutable('2026-01-01'),
            $config,
        );
        (new ReflectionProperty(PayrollPolicy::class, 'id'))->setValue($policy, 88);

        return $policy;
    }

    private function employee(int $salary): Employee
    {
        return new Employee(
            fullName: 'Тестов Сотрудник',
            position: 'Специалист',
            hireDate: new DateTimeImmutable('2020-01-01'),
            salary: $salary,
        );
    }

    private function allWorkingCalendar(int $year): ProductionCalendar
    {
        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $days[] = new ProductionCalendarDay($cursor, true);
            $cursor = $cursor->modify('+1 day');
        }

        return ProductionCalendar::fromDays($year, $days);
    }

    public function testIgnoreAbsencesKeepsSickLeaveBenefitButNotSalaryDeduction(): void
    {
        $policy = $this->policy();
        $employee = $this->employee(1000000);
        $calendar = $this->allWorkingCalendar(2026);
        $sickLeave = $this->payrollSickLeave();
        $absence = new PayrollAbsenceInterval(
            new DateTimeImmutable('2026-04-10'),
            new DateTimeImmutable('2026-04-19'),
            'sick_leave',
            'Больничный',
        );

        $result = (new PayrollCalculator())->calculate(new PayrollCalculationInput(
            $employee,
            new DateTimeImmutable('2026-04-01'),
            new DateTimeImmutable('2026-04-30'),
            $policy,
            $calendar,
            new EmployeePayrollProfile(1),
            absences: [$absence],
            sickLeaves: [$sickLeave],
            considerAbsences: false,
        ));

        $this->assertSame('ignore', $result->breakdown['absenceAccounting']);
        $this->assertSame(30, $result->breakdown['days']['workedWorkingDays']);
        $this->assertSame(10, $result->breakdown['days']['sickLeaveWorkingDays']);
        $this->assertSame(1000000, $result->breakdown['salary']['proratedKopecks']);
        // Оклад 1 000 000 + доля работодателя по больничному 300 000.
        $this->assertSame(1300000, $result->amount->gross);
        $this->assertSame(169000, $result->amount->ndfl);
        $this->assertSame(390000, $result->amount->contributions);
        $this->assertSame(1131000, $result->amount->net);
        $this->assertCount(1, $result->breakdown['sickLeaves']);
        $this->assertSame(300000, $result->breakdown['sickLeaves'][0]['employerAmount']);
    }

    private function payrollSickLeave(): PayrollSickLeave
    {
        $days = [];
        $cursor = new DateTimeImmutable('2026-04-10');
        for ($index = 0; $index < 10; $index++) {
            $days[] = [
                'date' => $cursor->format('Y-m-d'),
                'payer' => $index < 3 ? 'employer' : 'sfr',
                'amountKopecks' => 100000,
            ];
            $cursor = $cursor->modify('+1 day');
        }

        return new PayrollSickLeave(
            15,
            'ЭЛН-15',
            '2026-04-10',
            '2026-04-19',
            'general_illness',
            $days,
        );
    }

    /**
     * @param list<array{date: string, payer: string, amountKopecks: int}> $dailyDetail
     */
    private function sumDailyDetail(array $dailyDetail, string $payer): int
    {
        $sum = 0;
        foreach ($dailyDetail as $day) {
            if ($day['payer'] === $payer) {
                $sum += $day['amountKopecks'];
            }
        }

        return $sum;
    }
}
