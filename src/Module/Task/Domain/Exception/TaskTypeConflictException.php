<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskTypeConflictException extends \RuntimeException
{
    private int $usageCount = 0;

    public static function duplicateName(string $name): self
    {
        return new self("Task type with name \"{$name}\" already exists.");
    }

    public static function inUse(int $typeId, int $usageCount): self
    {
        $exception = new self("Task type {$typeId} is used by {$usageCount} tasks.");
        $exception->usageCount = $usageCount;

        return $exception;
    }

    public function getUsageCount(): int
    {
        return $this->usageCount;
    }
}
