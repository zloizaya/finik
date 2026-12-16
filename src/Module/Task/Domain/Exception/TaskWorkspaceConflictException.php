<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskWorkspaceConflictException extends \RuntimeException
{
    private int $usageCount = 0;

    public static function duplicateName(string $name): self
    {
        return new self("Task workspace with name \"{$name}\" already exists.");
    }

    public static function defaultCannotBeDeleted(): self
    {
        return new self('Default task workspace cannot be deleted.');
    }

    public static function inUse(int $workspaceId, int $usageCount): self
    {
        $exception = new self("Task workspace {$workspaceId} is used by {$usageCount} tasks.");
        $exception->usageCount = $usageCount;

        return $exception;
    }

    public function getUsageCount(): int
    {
        return $this->usageCount;
    }
}
