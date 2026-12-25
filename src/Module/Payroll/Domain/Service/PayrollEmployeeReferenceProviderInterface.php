<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\ValueObject\PayrollContractReference;
use App\Module\Payroll\Domain\ValueObject\PayrollHrOrderReference;

/**
 * Опциональный провайдер ссылок на кадровые документы (адаптер Employee).
 */
interface PayrollEmployeeReferenceProviderInterface
{
    public function hrOrder(int $id): ?PayrollHrOrderReference;

    public function contract(int $id): ?PayrollContractReference;
}
