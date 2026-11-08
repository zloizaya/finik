<?php

declare(strict_types=1);

namespace App\Module\Transaction\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TransactionAnalyticsInvalidException extends \RuntimeException
{
    public static function forField(string $field): self
    {
        return new self("Invalid transaction analytics field: {$field}.");
    }

    public static function categoryMismatch(): self
    {
        return new self('Article category does not match transaction category.');
    }
}
