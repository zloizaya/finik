<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Снимок кадрового приказа, необходимый Payroll без зависимости от Employee.
 *
 * @psalm-immutable
 */
final readonly class PayrollHrOrderReference
{
    public function __construct(
        public int $id,
        public int $employeeId,
        public string $type,
        public DateTimeImmutable $date,
        public string $number,
        public array $payload = [],
    ) {
    }
}
