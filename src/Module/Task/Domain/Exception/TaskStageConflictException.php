<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskStageConflictException extends \RuntimeException
{
    private int $usageCount = 0;

    public static function duplicateName(int $workspaceId, string $name): self
    {
        return new self("Task stage with name \"{$name}\" already exists in workspace {$workspaceId}.");
    }

    public static function inUse(int $stageId, int $usageCount): self
    {
        $exception = new self("Task stage {$stageId} is used by {$usageCount} tasks.");
        $exception->usageCount = $usageCount;

        return $exception;
    }

    public static function cannotDeleteLastStage(int $workspaceId): self
    {
        return new self("Cannot delete the last task stage of workspace {$workspaceId}.");
    }

    public function getUsageCount(): int
    {
        return $this->usageCount;
    }
}
