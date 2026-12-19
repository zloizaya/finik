<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskWorkspaceValidationException extends \RuntimeException
{
    public static function invalidName(): self
    {
        return new self('Task workspace name must not be empty or longer than 128 characters.');
    }

    public static function invalidDescription(): self
    {
        return new self('Task workspace description must be at most 500 characters.');
    }

    public static function invalidColor(string $color): self
    {
        return new self("Color must match #RRGGBB, {$color} given.");
    }

    public static function invalidStage(string $field): self
    {
        return new self("Stage field {$field} must reference a stage of this workspace.");
    }
}
