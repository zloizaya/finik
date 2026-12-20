<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Результат расчёта пособия: информационная или выплачиваемая работодателем
 * часть, график по месяцам и налоги (только для employer_paid).
 *
 * @psalm-immutable
 */
final readonly class BenefitCalculationResult
{
    /**
     * @param list<array<string, mixed>> $accruals
     * @param array<string, mixed> $breakdown
     * @param list<string> $warnings
     */
    public function __construct(
        public int $grossAmount,
        public int $informationalAmount,
        public int $employerAmount,
        public int $ndfl,
        public int $contributions,
        public int $netAmount,
        public int $taxableIncome,
        public string $currency,
        public ?int $policyId,
        public array $accruals,
        public array $breakdown,
        public array $warnings = [],
    ) {
        if ($grossAmount < 0 || $informationalAmount < 0 || $employerAmount < 0 || $ndfl < 0 || $contributions < 0 || $netAmount < 0) {
            throw new InvalidArgumentException('Benefit amounts must not be negative.');
        }
        if ($informationalAmount + $employerAmount !== $grossAmount) {
            throw new InvalidArgumentException('Benefit gross must equal informational plus employer amounts.');
        }
        if ($employerAmount > 0 && $netAmount !== $employerAmount - $ndfl) {
            throw new InvalidArgumentException('Benefit net must equal employer amount minus NDFL.');
        }
        if ($employerAmount === 0 && $netAmount !== 0) {
            throw new InvalidArgumentException('Informational benefit net must be zero.');
        }
    }
}
