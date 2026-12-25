<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use RuntimeException;

final class EmployeeDocumentKindNotFoundException extends RuntimeException
{
    public static function forId(int $id): self
    {
        return new self(sprintf('Вид документа #%d не найден.', $id));
    }
}
