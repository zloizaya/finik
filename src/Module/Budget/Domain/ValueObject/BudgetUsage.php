<?php

declare(strict_types=1);

namespace App\Module\Budget\Domain\ValueObject;

final class BudgetUsage
{
    public int $percent = 0;

    public function __construct(
        public readonly int $spent,
        public readonly int $limit,
        public readonly int $thresholdPercent,
        ?int $percent = null,
    ) {
        $this->percent = $percent ?? ($limit <= 0 ? 0 : (int) (($spent * 100) / $limit));
    }

    public function getSpent(): int
    {
        return $this->spent;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function getThresholdPercent(): int
    {
        return $this->thresholdPercent;
    }

    public function isThresholdExceeded(): bool
    {
        return $this->percent >= $this->thresholdPercent;
    }
}
