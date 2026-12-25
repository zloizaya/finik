<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class EnforcementWithholdingStatusConflictException extends \RuntimeException
{
    public static function cannotTransfer(string $status): self
    {
        return new self(sprintf('Enforcement withholding in status "%s" cannot be marked transferred.', $status));
    }
}
