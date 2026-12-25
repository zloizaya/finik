<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use RuntimeException;

final class EmployeeDocumentNotFoundException extends RuntimeException
{
    public static function forId(int $id): self
    {
        return new self(sprintf('Документ сотрудника #%d не найден.', $id));
    }
}
