<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use DateTimeImmutable;

interface PayrollDebtServiceInterface
{
    /**
     * @return array{
     *     items: list<array<string, mixed>>,
     *     totalsByCurrency: list<array{currency: string, accrued: int, paid: int, remaining: int}>,
     *     total: int
     * }
     */
    public function report(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $employeeId = null,
        ?int $departmentId = null,
        ?string $currency = null,
    ): array;
}
