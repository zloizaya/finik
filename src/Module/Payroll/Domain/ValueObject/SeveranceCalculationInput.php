<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;

/**
 * Вход расчёта при увольнении.
 *
 * @psalm-immutable
 */
final readonly class SeveranceCalculationInput
{
    public function __construct(
        public Employee $employee,
        public \DateTimeImmutable $terminationDate,
        public int $severanceDays,
        public int $severanceMultiplierBps,
        public int $unusedVacationDays,
        public PayrollPolicyConfig $config,
        public EmployeePayrollProfile $profile,
        public AverageEarningsResult $average,
        public int $priorTaxableBase = 0,
        public int $priorNdfl = 0,
        public int $priorContributionBase = 0,
        public int $priorContributions = 0,
        public ?int $policyId = null,
    ) {
    }
}
