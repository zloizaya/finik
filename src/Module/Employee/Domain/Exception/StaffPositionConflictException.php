<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use DomainException;

final class StaffPositionConflictException extends DomainException
{
    public static function duplicateCode(string $code): self { return new self("Staff position code {$code} already exists."); }
}
