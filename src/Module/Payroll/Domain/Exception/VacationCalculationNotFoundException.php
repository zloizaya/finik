<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class VacationCalculationNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self('Vacation calculation not found.');
    }
}
