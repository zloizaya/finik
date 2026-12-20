<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Снимок трудового договора для расчёта при увольнении.
 *
 * @psalm-immutable
 */
final readonly class PayrollContractReference
{
    public function __construct(
        public int $id,
        public int $employeeId,
        public string $status,
        public DateTimeImmutable $startDate,
        public ?DateTimeImmutable $terminationDate,
    ) {
    }
}
