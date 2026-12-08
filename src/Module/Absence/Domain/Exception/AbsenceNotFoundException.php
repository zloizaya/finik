<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class AbsenceNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Absence {$id} not found.");
    }
}
