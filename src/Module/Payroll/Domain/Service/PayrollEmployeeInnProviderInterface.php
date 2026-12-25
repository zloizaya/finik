<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

/**
 * Опциональный провайдер ИНН сотрудника из документов Employee.
 */
interface PayrollEmployeeInnProviderInterface
{
    public function innForEmployee(int $employeeId): ?string;
}
