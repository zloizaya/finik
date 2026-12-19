<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use RuntimeException;

final class EmployeeDocumentConflictException extends RuntimeException
{
    public static function duplicate(string $number): self
    {
        return new self(sprintf('Документ с таким видом и номером "%s" уже существует.', $number));
    }
}
