<?php

declare(strict_types=1);

namespace App\Module\Currency\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class CurrencyValidationException extends \RuntimeException
{
    private bool $conflict = false;

    public static function invalidField(string $field): self
    {
        return new self("Invalid currency field: {$field}.");
    }

    public static function alreadyExists(string $code): self
    {
        $exception = new self("Currency {$code} already exists.");
        $exception->conflict = true;

        return $exception;
    }

    public static function immutableCode(): self
    {
        return new self('Currency code cannot be changed.');
    }

    public static function baseCurrencyNotAvailable(string $code): self
    {
        return new self("Base currency {$code} does not exist or is inactive.");
    }

    /**
     * Конфликт уникальности (409), а не ошибка входных данных (422).
     */
    public function isConflict(): bool
    {
        return $this->conflict;
    }
}
