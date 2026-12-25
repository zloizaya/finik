<?php

declare(strict_types=1);

namespace App\Module\Transaction\Domain\ValueObject;

/** Управленческая аналитика операции: товар, сотрудник. */
final readonly class TransactionAnalytics
{
    public function __construct(
        public ?int $productId = null,
        public ?int $employeeId = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->productId === null && $this->employeeId === null;
    }
}
