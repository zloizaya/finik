<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Снимок отсутствия для проверки/автозаполнения отпуска.
 *
 * @psalm-immutable
 */
final readonly class PayrollAbsenceReference
{
    public function __construct(
        public int $id,
        public int $employeeId,
        public DateTimeImmutable $startDate,
        public DateTimeImmutable $endDate,
        public string $typeCode = 'other',
    ) {
    }
}
