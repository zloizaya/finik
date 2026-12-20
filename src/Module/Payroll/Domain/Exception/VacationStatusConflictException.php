<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class VacationStatusConflictException extends \RuntimeException
{
    public static function notDraft(string $status, string $action): self
    {
        return new self(sprintf('Vacation calculation in status "%s" cannot be %s.', $status, $action));
    }

    public static function cannotTransition(string $from, string $to): self
    {
        return new self(sprintf('Vacation calculation cannot transition from "%s" to "%s".', $from, $to));
    }
}
