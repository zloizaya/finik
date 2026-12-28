<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

interface PayrollDefaultNdflPayerSynchronizerInterface
{
    /**
     * Updates NDFL payer for all existing employees and recalculates their calculated accruals.
     *
     * @return int Number of updated employees.
     */
    public function apply(string $ndflPayer): int;
}
