<?php

declare(strict_types=1);

namespace App\Module\Currency\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class CurrencyNotFoundException extends \RuntimeException
{
    public static function forCode(string $code): self
    {
        return new self("Currency {$code} not found.");
    }
}
