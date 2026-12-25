<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskStageValidationException extends \RuntimeException
{
    public static function invalidName(): self
    {
        return new self('Task stage name must not be empty or longer than 128 characters.');
    }

    public static function invalidColor(string $color): self
    {
        return new self("Color must match #RRGGBB, {$color} given.");
    }

    public static function invalidWorkspace(): self
    {
        return new self('workspaceId must reference an existing task workspace.');
    }

    public static function invalidStageIds(): self
    {
        return new self('Reorder must contain every stage of the workspace exactly once.');
    }
}
