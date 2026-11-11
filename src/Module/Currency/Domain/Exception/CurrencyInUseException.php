<?php

declare(strict_types=1);

namespace App\Module\Currency\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class CurrencyInUseException extends \RuntimeException
{
    public static function forCode(string $code, int $usageCount = 0): self
    {
        $suffix = $usageCount > 0 ? " (used {$usageCount} times)" : '';

        return new self("Currency {$code} is in use and cannot be deleted{$suffix}.");
    }
}
