<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskStageNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Task stage {$id} not found.");
    }
}
