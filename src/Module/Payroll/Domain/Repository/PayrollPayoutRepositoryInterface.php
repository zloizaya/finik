<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\PayrollPayout;

interface PayrollPayoutRepositoryInterface
{
    /** @return list<PayrollPayout> */
    public function findBySource(string $sourceType, int $sourceId): array;

    /** @return list<PayrollPayout> */
    public function findByEmployee(int $employeeId): array;

    /** @return list<PayrollPayout> */
    public function findAll(): array;

    public function save(PayrollPayout $payout): void;
}
