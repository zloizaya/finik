<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DepartmentNameAlreadyExistsException extends \RuntimeException
{
    public static function forName(string $name): self
    {
        return new self("Department '{$name}' already exists.");
    }
}
