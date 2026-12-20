<?php

declare(strict_types=1);

namespace App\Module\Employee\Application\Service;

use App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface;
use App\Module\Employee\Domain\Repository\HrOrderRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollEmployeeReferenceProviderInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollContractReference;
use App\Module\Payroll\Domain\ValueObject\PayrollHrOrderReference;

final readonly class EmployeePayrollReferenceProvider implements PayrollEmployeeReferenceProviderInterface
{
    public function __construct(
        private HrOrderRepositoryInterface $orders,
        private EmploymentContractRepositoryInterface $contracts,
    ) {
    }

    public function hrOrder(int $id): ?PayrollHrOrderReference
    {
        $order = $this->orders->findById($id);
        if ($order === null) {
            return null;
        }

        return new PayrollHrOrderReference(
            $order->getId() ?? $id,
            $order->getEmployeeId(),
            $order->getType()->value,
            $order->getDate(),
            $order->getNumber(),
            $order->getPayload(),
        );
    }

    public function contract(int $id): ?PayrollContractReference
    {
        $contract = $this->contracts->findById($id);
        if ($contract === null) {
            return null;
        }

        return new PayrollContractReference(
            $contract->getId() ?? $id,
            $contract->getEmployeeId(),
            $contract->getStatus()->value,
            $contract->getStartDate(),
            $contract->getTerminationDate(),
        );
    }
}
