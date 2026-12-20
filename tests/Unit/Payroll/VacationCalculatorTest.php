<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Service\AverageEarningsCalculator;
use App\Module\Payroll\Domain\Service\VacationCalculator;
use App\Module\Payroll\Domain\ValueObject\AverageEarningsInput;
use App\Module\Payroll\Domain\ValueObject\PayrollAveragePayment;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Module\Payroll\Domain\ValueObject\VacationCalculationInput;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class VacationCalculatorTest extends Unit
{
    public function testCalculatesVacationPayNdflContributionsAndManualOverride(): void
    {
        $config = PayrollPolicyConfig::fromArray([
            'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
            'contributionBaseLimitKopecks' => 100000000,
            'contributionTariffs' => [['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510]],
        ]);
        $average = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2025-01-01'),
            new DateTimeImmutable('2025-12-31'),
            [new PayrollAveragePayment(1, new DateTimeImmutable('2025-01-01'), new DateTimeImmutable('2025-01-31'), 36500000)],
            1,
            293,
            null,
            [],
            [],
            [],
            null,
            100000,
        ));
        $employee = new Employee('Тестов Тест', 'Специалист', new DateTimeImmutable('2020-01-01'), 1000000);
        $result = (new VacationCalculator())->calculate(new VacationCalculationInput(
            $employee,
            new DateTimeImmutable('2026-01-10'),
            new DateTimeImmutable('2026-01-23'),
            14,
            $config,
            new EmployeePayrollProfile(1),
            $average,
        ));

        $this->assertSame(1400000, $result->gross);
        $this->assertSame(182000, $result->ndfl);
        $this->assertSame(420000, $result->contributions);
        $this->assertSame(1218000, $result->net);
        $this->assertSame(100000, $result->breakdown['averageDailyKopecks']);
        $this->assertSame(1400000, $result->breakdown['vacationPayKopecks']);
        $this->assertSame(['manual_average_daily_used'], $result->warnings);
    }

    public function testUsesPriorYtdForProgressiveNdfl(): void
    {
        $config = PayrollPolicyConfig::fromArray([
            'ndflBrackets' => [
                ['upToKopecks' => 1000000, 'rateBps' => 1300],
                ['upToKopecks' => null, 'rateBps' => 1500],
            ],
            'contributionBaseLimitKopecks' => 100000000,
            'contributionTariffs' => [['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510]],
        ]);
        $average = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2025-01-01'),
            new DateTimeImmutable('2025-01-31'),
            [],
            1,
            293,
            null,
            [],
            [],
            [],
            0,
            100000,
        ));
        $employee = new Employee('Тестов Тест', 'Специалист', new DateTimeImmutable('2020-01-01'), 1000000);
        $result = (new VacationCalculator())->calculate(new VacationCalculationInput(
            $employee,
            new DateTimeImmutable('2026-01-10'),
            new DateTimeImmutable('2026-01-11'),
            2,
            $config,
            new EmployeePayrollProfile(1),
            $average,
            900000,
            117000,
            900000,
            270000,
            55,
        ));

        // База 200 000, YTD 1 100 000: 13% с 1 000 000 = 130 000,
        // 15% со 100 000 = 15 000; минус 117 000 = 28 000.
        $this->assertSame(200000, $result->gross);
        $this->assertSame(28000, $result->ndfl);
        $this->assertSame(1100000, $result->breakdown['ndfl']['cumulativeTaxableBase']);
        $this->assertSame(117000, $result->breakdown['ndfl']['priorWithheld']);
        $this->assertSame(55, $result->policyId);
    }
}
