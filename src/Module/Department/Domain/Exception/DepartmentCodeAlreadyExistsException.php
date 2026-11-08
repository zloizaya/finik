<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DepartmentCodeAlreadyExistsException extends \RuntimeException
{
    public static function forCode(string $code): self
    {
        return new self("Department code '{$code}' already exists.");
    }
}
