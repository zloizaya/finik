<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Enum\BenefitKind;
use App\Module\Payroll\Domain\Enum\BenefitMode;
use App\Module\Payroll\Domain\Service\BenefitCalculator;
use App\Module\Payroll\Domain\ValueObject\BenefitCalculationInput;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Shared\Domain\Money\Rounding;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class BenefitCalculatorTest extends Unit
{
    public function testMaternityInformationalUsesTwoYears100PercentAndSchedule(): void
    {
        $result = (new BenefitCalculator())->calculate($this->input(
            kind: BenefitKind::MATERNITY,
            mode: BenefitMode::INFORMATIONAL,
            earnings1: 36500000,
            earnings2: 36500000,
        ));

        // (36 500 000 + 36 500 000) / 730 = 100 000 в день × 140 = 14 000 000.
        $this->assertSame(14000000, $result->grossAmount);
        $this->assertSame(14000000, $result->informationalAmount);
        $this->assertSame(0, $result->employerAmount);
        $this->assertSame(0, $result->ndfl);
        $this->assertSame(0, $result->contributions);
        $this->assertSame(0, $result->netAmount);
        $this->assertSame(100000, $result->breakdown['benefit']['dailyBenefitKopecks']);
        $this->assertSame(140, $result->breakdown['benefit']['days']);
        $this->assertCount(5, $result->accruals);
        $sum = array_sum(array_map(static fn (array $row): int => (int) $row['grossAmount'], $result->accruals));
        $this->assertSame(14000000, $sum);
        $this->assertTrue($result->accruals[0]['isInformational']);
    }

    public function testMaternityCasesLimitsExcludedDaysMrotAndEmployerTaxes(): void
    {
        $complicated = (new BenefitCalculator())->calculate($this->input(
            kind: BenefitKind::MATERNITY,
            mode: BenefitMode::EMPLOYER_PAID,
            earnings1: 36500000,
            earnings2: 36500000,
            maternityCase: 'complicated',
        ));
        $this->assertSame(15600000, $complicated->grossAmount);
        $this->assertSame(15600000, $complicated->employerAmount);
        $this->assertSame(2028000, $complicated->ndfl);
        $this->assertSame(4680000, $complicated->contributions);
        $this->assertSame(13572000, $complicated->netAmount);

        $multiple = (new BenefitCalculator())->calculate($this->input(
            kind: BenefitKind::MATERNITY,
            mode: BenefitMode::INFORMATIONAL,
            earnings1: 0,
            earnings2: 0,
            maternityCase: 'multiple',
            configOverrides: ['mrotKopecks' => 2709300],
        ));
        $mrotDaily = Rounding::halfUp(2709300 * 24, 730);
        $this->assertSame($mrotDaily * 194, $multiple->grossAmount);
        $this->assertContains('mrot_daily_floor_applied', $multiple->warnings);

        $limited = (new BenefitCalculator())->calculate($this->input(
            kind: BenefitKind::MATERNITY,
            mode: BenefitMode::INFORMATIONAL,
            earnings1: 60000000,
            earnings2: 60000000,
            excludedDays: 30,
            configOverrides: [
                'benefitBaseLimits' => [
                    ['year' => 2024, 'limitKopecks' => 50000000],
                    ['year' => 2025, 'limitKopecks' => 50000000],
                ],
            ],
        ));
        $expectedDaily = Rounding::halfUp(100000000, 700);
        $this->assertSame($expectedDaily * 140, $limited->grossAmount);
        $this->assertContains('reference_year_2024_limit_applied', $limited->warnings);
        $this->assertContains('reference_year_2025_limit_applied', $limited->warnings);
        $this->assertContains('excluded_days_applied', $limited->warnings);
    }

    public function testChildcareMonthlyScheduleMinMaxChildOrderAndManualCorrection(): void
    {
        $result = (new BenefitCalculator())->calculate($this->input(
            kind: BenefitKind::CHILDCARE,
            mode: BenefitMode::EMPLOYER_PAID,
            earnings1: 36500000,
            earnings2: 36500000,
            startDate: '2026-01-01',
            endDate: null,
            childOrder: 1,
        ));
        // 100 000 × 30,4 = 3 040 000; 40% = 1 216 000 в месяц × 18 месяцев.
        $this->assertSame(1216000, $result->breakdown['benefit']['rawMonthlyKopecks']);
        $this->assertCount(18, $result->accruals);
        $this->assertSame(18 * 1216000, $result->grossAmount);
        $this->assertSame(Rounding::halfUp($result->grossAmount * 1300, 10000), $result->ndfl);
        $this->assertSame(
            $result->ndfl,
            array_sum(array_map(static fn (array $row): int => (int) $row['ndfl'], $result->accruals)),
        );

        $min = (new BenefitCalculator())->calculate($this->input(
            kind: BenefitKind::CHILDCARE,
            mode: BenefitMode::INFORMATIONAL,
            earnings1: 0,
            earnings2: 0,
            startDate: '2026-01-01',
            endDate: null,
            childOrder: 2,
            configOverrides: [
                'childcareMinFirstKopecks' => 300000,
                'childcareMinSecondKopecks' => 400000,
                'childcareMaxKopecks' => 350000,
            ],
        ));
        $this->assertSame(350000, $min->breakdown['benefit']['rawMonthlyKopecks']);
        $this->assertContains('childcare_min_applied', $min->warnings);
        $this->assertContains('childcare_max_applied', $min->warnings);

        $manual = (new BenefitCalculator())->calculate($this->input(
            kind: BenefitKind::CHILDCARE,
            mode: BenefitMode::INFORMATIONAL,
            earnings1: 36500000,
            earnings2: 36500000,
            startDate: '2026-01-01',
            endDate: '2026-02-28',
            manualAmount: 900000,
        ));
        $this->assertSame(900000, $manual->grossAmount);
        $this->assertSame(900000, array_sum(array_map(static fn (array $row): int => (int) $row['grossAmount'], $manual->accruals)));
        $this->assertContains('manual_amount_override_used', $manual->warnings);
    }

    /**
     * @param array<string, mixed> $configOverrides
     */
    private function input(
        BenefitKind $kind,
        BenefitMode $mode,
        int $earnings1,
        int $earnings2,
        string $maternityCase = 'normal',
        int $childOrder = 1,
        string $startDate = '2026-03-01',
        ?string $endDate = null,
        int $excludedDays = 0,
        ?int $manualAmount = null,
        array $configOverrides = [],
    ): BenefitCalculationInput {
        $config = PayrollPolicyConfig::fromArray(array_merge([
            'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
            'contributionBaseLimitKopecks' => 100000000,
            'contributionTariffs' => [['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510]],
        ], $configOverrides));
        $employee = new Employee('Тестов Тест', 'Специалист', new DateTimeImmutable('2020-01-01'), 1000000);

        return new BenefitCalculationInput(
            $employee,
            $kind,
            $mode,
            new DateTimeImmutable($startDate),
            $endDate !== null ? new DateTimeImmutable($endDate) : null,
            $maternityCase,
            $childOrder,
            $config,
            new EmployeePayrollProfile(1),
            $earnings1,
            $earnings2,
            false,
            false,
            $excludedDays,
            $manualAmount,
        );
    }
}
