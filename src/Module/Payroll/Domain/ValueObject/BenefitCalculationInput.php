<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Enum\BenefitKind;
use App\Module\Payroll\Domain\Enum\BenefitMode;

/**
 * Вход расчёта пособия.
 *
 * @psalm-immutable
 */
final readonly class BenefitCalculationInput
{
    public function __construct(
        public Employee $employee,
        public BenefitKind $kind,
        public BenefitMode $mode,
        public \DateTimeImmutable $startDate,
        public ?\DateTimeImmutable $endDate,
        public string $maternityCase,
        public int $childOrder,
        public PayrollPolicyConfig $config,
        public EmployeePayrollProfile $profile,
        public int $earningsYear1,
        public int $earningsYear2,
        public bool $earningsYear1Manual = false,
        public bool $earningsYear2Manual = false,
        public int $excludedDays = 0,
        public ?int $manualAmountKopecks = null,
        public int $priorTaxableBase = 0,
        public int $priorNdfl = 0,
        public int $priorContributionBase = 0,
        public int $priorContributions = 0,
        public ?int $policyId = null,
    ) {
    }
}
