<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class FundValidationException extends \RuntimeException
{
    public static function invalidField(string $field): self
    {
        return new self("Invalid fund field: {$field}.");
    }

    public static function invalidTargetAmount(): self
    {
        return new self('Target amount must be greater than or equal to zero.');
    }

    public static function invalidAmount(): self
    {
        return new self('Allocation amount must not be zero.');
    }

    public static function insufficientBalance(int $requested, int $available): self
    {
        return new self(
            "Withdrawal {$requested} exceeds available fund balance {$available}.",
        );
    }

    public static function missingWallet(int $id): self
    {
        return new self("Wallet {$id} not found.");
    }

    public static function missingLegalEntity(int $id): self
    {
        return new self("Legal entity {$id} not found.");
    }
}
