<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

/**
 * Результат расчёта среднего заработка.
 *
 * @psalm-immutable
 */
final readonly class AverageEarningsResult
{
    /**
     * @param list<array<string, mixed>> $months
     * @param list<array<string, mixed>> $excludedPayments
     * @param list<string> $warnings
     * @param array<string, mixed> $breakdown
     */
    public function __construct(
        public int $earningsKopecks,
        public int $averageDailyKopecks,
        public int $denominatorTenths,
        public int $denominatorDays,
        public array $months,
        public array $excludedPayments,
        public array $warnings,
        public array $breakdown,
    ) {
    }
}
