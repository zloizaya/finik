<?php

declare(strict_types=1);

namespace App\Module\Transaction\Domain\ValueObject;

/** Управленческая аналитика операции: статья, товар, сотрудник. */
final readonly class TransactionAnalytics
{
    public function __construct(
        public ?int $articleId = null,
        public ?int $productId = null,
        public ?int $employeeId = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->articleId === null && $this->productId === null && $this->employeeId === null;
    }

    public function hasArticle(): bool
    {
        return $this->articleId !== null;
    }
}
