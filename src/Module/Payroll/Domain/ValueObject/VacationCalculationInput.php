<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;

/**
 * Вход расчёта отпускных.
 *
 * @psalm-immutable
 */
final readonly class VacationCalculationInput
{
    public function __construct(
        public Employee $employee,
        public \DateTimeImmutable $startDate,
        public \DateTimeImmutable $endDate,
        public int $days,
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
