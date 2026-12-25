<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\ValueObject\PayrollAbsenceReference;

/**
 * Опциональный провайдер ссылок на отсутствия (адаптер Absence).
 */
interface PayrollAbsenceReferenceProviderInterface
{
    public function absence(int $id): ?PayrollAbsenceReference;
}
