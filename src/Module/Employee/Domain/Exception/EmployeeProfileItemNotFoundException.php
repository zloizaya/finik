<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use DomainException;

final class EmployeeProfileItemNotFoundException extends DomainException
{
    public static function forKind(string $kind, int $id): self
    {
        return new self(sprintf('Employee profile item %s #%d not found.', $kind, $id));
    }
}
