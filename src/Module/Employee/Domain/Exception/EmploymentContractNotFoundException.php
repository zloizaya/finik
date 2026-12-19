<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use DomainException;

final class EmploymentContractNotFoundException extends DomainException
{
    public static function forId(int $id): self { return new self("Employment contract {$id} not found."); }
}
