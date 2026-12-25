<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use RuntimeException;

final class EmployeeDocumentKindConflictException extends RuntimeException
{
    public static function duplicateCode(string $code): self
    {
        return new self(sprintf('Вид документа с кодом "%s" уже существует.', $code));
    }
}
