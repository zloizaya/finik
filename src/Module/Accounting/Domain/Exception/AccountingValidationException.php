<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class AccountingValidationException extends \RuntimeException
{
    public static function invalid(string $message): self
    {
        return new self($message);
    }

    public static function unbalanced(int $debit, int $credit): self
    {
        return new self("Accounting entry is unbalanced: debit {$debit}, credit {$credit}.");
    }

    public static function emptyLines(): self
    {
        return new self('Accounting entry must contain at least one line.');
    }

    public static function inactiveAccount(int $accountId): self
    {
        return new self("Accounting account {$accountId} is inactive.");
    }

    public static function invalidAmount(int $amount): self
    {
        return new self("Accounting amount must be non-negative, {$amount} given.");
    }

    public static function invalidPeriod(string $period): self
    {
        return new self("Accounting period must match YYYY-MM, {$period} given.");
    }

    public static function invalidAccountType(string $accountType): self
    {
        return new self("Unknown accounting account type {$accountType}.");
    }
}
