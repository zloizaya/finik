<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class AbsenceTypeNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Absence type {$id} not found.");
    }

    public static function forCode(string $code): self
    {
        return new self("Absence type with code \"{$code}\" not found.");
    }
}
