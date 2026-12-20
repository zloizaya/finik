<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Service\AverageEarningsCalculator;
use App\Module\Payroll\Domain\Service\SeveranceCalculator;
use App\Module\Payroll\Domain\ValueObject\AverageEarningsInput;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\SeveranceCalculationInput;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class SeveranceCalculatorTest extends Unit
{
    public function testSeveranceExemptWithinLimitVacationCompensationTaxable(): void
    {
        $result = (new SeveranceCalculator())->calculate($this->input(50000, 30, 10, []));
        $this->assertSame(1500000, $result->breakdown['severanceAmountKopecks']);
        $this->assertSame(1500000, $result->breakdown['exemptAmountKopecks']);
        $this->assertSame(500000, $result->breakdown['vacationCompensationKopecks']);
        $this->assertSame(500000, $result->taxableIncome);
        $this->assertSame(2000000, $result->gross);
        $this->assertSame(65000, $result->ndfl);
        $this->assertSame(150000, $result->contributions);
        $this->assertSame(1935000, $result->net);
        $this->assertContains('severance_exempt_within_limit', $result->warnings);
    }

    public function testExcessSeveranceOverConfiguredLimitIsTaxable(): void
    {
        $result = (new SeveranceCalculator())->calculate($this->input(
            50000,
            30,
            10,
            ['severanceExemptLimitKopecks' => 1000000],
        ));
        $this->assertSame(1000000, $result->breakdown['exemptAmountKopecks']);
        $this->assertSame(500000, $result->breakdown['taxableSeveranceKopecks']);
        $this->assertSame(1000000, $result->taxableIncome);
        $this->assertSame(2000000, $result->gross);
        $this->assertSame(130000, $result->ndfl);
        $this->assertSame(300000, $result->contributions);
        $this->assertSame(1870000, $result->net);
        $this->assertContains('severance_excess_over_exempt_limit_taxable', $result->warnings);
    }

    public function testMultiplierAndProgressivePriorYtd(): void
    {
        $result = (new SeveranceCalculator())->calculate($this->input(
            50000,
            30,
            0,
            [
                'ndflBrackets' => [
                    ['upToKopecks' => 1000000, 'rateBps' => 1300],
                    ['upToKopecks' => null, 'rateBps' => 1500],
                ],
                'severanceExemptLimitKopecks' => 0,
            ],
            20000,
            900000,
            117000,
            900000,
            270000,
        ));
        // 50 000 × 30 × 2 = 3 000 000; освобождено 0; YTD база 3 900 000:
        // 13% с 1 000 000 + 15% с 2 900 000 = 565 000; минус 117 000 = 448 000.
        $this->assertSame(3000000, $result->gross);
        $this->assertSame(448000, $result->ndfl);
        $this->assertSame(2552000, $result->net);
    }

    /**
     * @param array<string, mixed> $configOverrides
     */
    private function input(
        int $avgDaily,
        int $severanceDays,
        int $unusedVacationDays,
        array $configOverrides,
        int $multiplierBps = 10000,
        int $priorTaxableBase = 0,
        int $priorNdfl = 0,
        int $priorContributionBase = 0,
        int $priorContributions = 0,
    ): SeveranceCalculationInput {
        $config = PayrollPolicyConfig::fromArray(array_merge([
            'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
            'contributionBaseLimitKopecks' => 100000000,
            'contributionTariffs' => [['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510]],
        ], $configOverrides));
        $average = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2025-01-01'),
            new DateTimeImmutable('2025-12-31'),
            [],
            12,
            293,
            250,
            [],
            [],
            [],
            1000,
            $avgDaily,
        ));
        $employee = new Employee('Тестов Тест', 'Специалист', new DateTimeImmutable('2020-01-01'), 1000000);

        return new SeveranceCalculationInput(
            $employee,
            new DateTimeImmutable('2026-01-15'),
            $severanceDays,
            $multiplierBps,
            $unusedVacationDays,
            $config,
            new EmployeePayrollProfile(1),
            $average,
            $priorTaxableBase,
            $priorNdfl,
            $priorContributionBase,
            $priorContributions,
            77,
        );
    }
}
