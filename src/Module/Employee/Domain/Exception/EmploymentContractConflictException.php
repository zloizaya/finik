<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use DomainException;

final class EmploymentContractConflictException extends DomainException
{
    public static function activeMainExists(int $employeeId): self
    {
        return new self("Employee {$employeeId} already has an active main contract.");
    }

    public static function terminated(): self
    {
        return new self('Terminated contract cannot be changed.');
    }
}
