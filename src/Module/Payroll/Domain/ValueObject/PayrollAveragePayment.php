<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Начисление, участвующее в расчёте среднего заработка.
 *
 * @psalm-immutable
 */
final readonly class PayrollAveragePayment
{
    /**
     * @param array<array-key, mixed>|null $breakdown
     */
    public function __construct(
        public int $id,
        public DateTimeImmutable $periodStart,
        public DateTimeImmutable $periodEnd,
        public int $grossKopecks,
        public ?array $breakdown = null,
        public string $status = 'calculated',
    ) {
    }
}
