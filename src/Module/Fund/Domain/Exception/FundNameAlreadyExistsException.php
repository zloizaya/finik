<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class FundNameAlreadyExistsException extends \RuntimeException
{
    public static function forName(string $name): self
    {
        return new self("Fund '{$name}' already exists.");
    }
}
