<?php

declare(strict_types=1);

namespace App\Module\Payroll\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollDefaultNdflPayerSynchronizerInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryChangeRecalculatorInterface;

final readonly class PayrollDefaultNdflPayerSynchronizer implements PayrollDefaultNdflPayerSynchronizerInterface
{
    public function __construct(
        private EmployeeRepositoryInterface $employeeRepository,
        private PayrollSalaryChangeRecalculatorInterface $recalculator,
        private AuditServiceInterface $auditService,
    ) {}

    public function apply(string $ndflPayer): int
    {
        if (!in_array($ndflPayer, ['company', 'employee'], true)) {
            return 0;
        }

        $updated = 0;

        foreach ($this->employeeRepository->findAll() as $employee) {
            $oldNdflPayer = $employee->getNdflPayer();
            if ($oldNdflPayer === $ndflPayer) {
                continue;
            }

            $employee->setPayrollSettings(
                $ndflPayer,
                $employee->getPayoutFrequency(),
                $employee->getPaymentDay(),
                $employee->getPaymentDay2(),
                $employee->getPaymentWeekday(),
            );
            $this->employeeRepository->save($employee);

            $this->auditService->log(
                'employee',
                (string) $employee->getId(),
                AuditAction::Update,
                null,
                ['ndflPayer' => ['from' => $oldNdflPayer, 'to' => $ndflPayer]],
            );

            $this->recalculator->recalculateCalculatedForEmployee(
                (int) $employee->getId(),
                'ndfl_payer_changed',
            );
            $updated++;
        }

        return $updated;
    }
}
