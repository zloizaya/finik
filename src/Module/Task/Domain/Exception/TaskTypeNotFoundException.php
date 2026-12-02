<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskTypeNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Task type {$id} not found.");
    }
}
