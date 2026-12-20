<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Действующий исполнительный документ для расчёта удержания.
 *
 * @psalm-immutable
 */
final readonly class EnforcementDocumentInfo
{
    public function __construct(
        public int $id,
        public string $kind,
        public ?int $percentBps,
        public ?int $fixedAmountKopecks,
        public int $priority,
        public ?int $maxWithholdingBps,
        public DateTimeImmutable $periodStart,
        public ?DateTimeImmutable $periodEnd,
    ) {
    }
}
