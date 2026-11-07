<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DepartmentNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Department {$id} not found.");
    }
}
