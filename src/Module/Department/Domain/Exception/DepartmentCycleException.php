<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DepartmentCycleException extends \RuntimeException
{
    public static function detected(): self
    {
        return new self('Department hierarchy cannot contain cycles.');
    }
}
