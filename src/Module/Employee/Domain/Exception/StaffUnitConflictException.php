<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use DomainException;

final class StaffUnitConflictException extends DomainException
{
    public static function employeeAlreadyAssigned(int $employeeId): self
    {
        return new self("Employee {$employeeId} already has an active staff unit.");
    }
}
