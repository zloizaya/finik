<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Результат расчёта удержаний по исполнительным документам.
 *
 * @psalm-immutable
 */
final readonly class EnforcementCalculationResult
{
    /**
     * @param list<array<string, mixed>> $items
     * @param list<string> $warnings
     */
    public function __construct(
        public int $totalDeduction,
        public int $baseAmount,
        public int $capBps,
        public int $capAmount,
        public array $items,
        public array $warnings = [],
    ) {
        if ($totalDeduction < 0 || $baseAmount < 0 || $capAmount < 0) {
            throw new InvalidArgumentException('Enforcement amounts must not be negative.');
        }
    }
}
