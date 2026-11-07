<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DepartmentValidationException extends \RuntimeException
{
    public static function invalidField(string $field): self
    {
        return new self("Invalid department field: {$field}.");
    }

    public static function missingParent(int $id): self
    {
        return new self("Parent department {$id} not found.");
    }
}
