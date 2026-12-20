<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class VacationOverlapException extends \RuntimeException
{
    public static function create(): self
    {
        return new self('Vacation calculation overlaps another active vacation for this employee.');
    }

    /** @return array<string, mixed> */
    public function toErrorData(): array
    {
        return ['code' => 'vacation_overlap'];
    }
}
