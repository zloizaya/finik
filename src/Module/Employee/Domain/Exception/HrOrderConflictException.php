<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use DomainException;

final class HrOrderConflictException extends DomainException
{
    public static function signedNotEditable(): self { return new self('Signed order cannot be edited or deleted.'); }
    public static function cancelled(): self { return new self('Cancelled order cannot be changed.'); }
    public static function invalidTerminationOrder(): self
    {
        return new self('A termination order of type "termination" linked to this employee is required.');
    }
}
