<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DepartmentCannotBeOwnParentException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Department {$id} cannot be its own parent.");
    }
}
