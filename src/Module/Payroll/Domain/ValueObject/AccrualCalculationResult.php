<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Универсальный результат начисления (отпускные, расчёт при увольнении).
 * net = gross − НДФЛ; удержания по исполнительным листам применяются отдельно.
 *
 * @psalm-immutable
 */
final readonly class AccrualCalculationResult
{
    /**
     * @param array<string, mixed> $breakdown
     * @param list<string> $warnings
     */
    public function __construct(
        public int $gross,
        public int $ndfl,
        public int $contributions,
        public int $net,
        public int $taxableIncome,
        public string $currency,
        public ?int $policyId,
        public array $breakdown,
        public array $warnings = [],
    ) {
        if ($gross < 0 || $ndfl < 0 || $contributions < 0 || $net < 0 || $taxableIncome < 0) {
            throw new InvalidArgumentException('Accrual amounts must not be negative.');
        }
        if ($net !== $gross - $ndfl) {
            throw new InvalidArgumentException('Accrual net must equal gross minus NDFL.');
        }
    }
}
