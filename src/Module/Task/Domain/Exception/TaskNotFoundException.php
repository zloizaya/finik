<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self { return new self("Task {$id} not found."); }
}
