<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Вход расчёта среднего заработка (отпускные, выходное пособие).
 *
 * @psalm-immutable
 */
final readonly class AverageEarningsInput
{
    /**
     * @param list<PayrollAveragePayment> $payments
     * @param list<string> $excludedLineCodes
     * @param list<int> $excludedPaymentIds
     * @param list<array{from: string, to: string}> $excludedPeriods
     */
    public function __construct(
        public DateTimeImmutable $windowStart,
        public DateTimeImmutable $windowEnd,
        public array $payments,
        public int $months,
        public int $daysPerMonthTenths = 293,
        public ?int $workingDaysInWindow = null,
        public array $excludedLineCodes = [],
        public array $excludedPaymentIds = [],
        public array $excludedPeriods = [],
        public ?int $manualEarningsKopecks = null,
        public ?int $manualAverageDailyKopecks = null,
    ) {
    }
}
