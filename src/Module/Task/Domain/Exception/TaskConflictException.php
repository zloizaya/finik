<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskConflictException extends \RuntimeException
{
    public static function alreadyCompleted(int $id): self
    {
        return new self("Task {$id} is already completed.");
    }
    public static function notCompleted(int $id): self
    {
        return new self("Task {$id} is not completed.");
    }
    public static function doneStageNotConfigured(int $workspaceId): self
    {
        return new self("Done stage is not configured for task workspace {$workspaceId}.");
    }
}
