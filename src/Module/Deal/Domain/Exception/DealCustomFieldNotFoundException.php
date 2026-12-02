<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DealCustomFieldNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Deal custom field {$id} not found.");
    }

    public static function forCode(string $code): self
    {
        return new self("Deal custom field \"{$code}\" not found.");
    }
}
