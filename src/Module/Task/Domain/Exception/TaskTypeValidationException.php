<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskTypeValidationException extends \RuntimeException
{
    public static function invalidName(): self
    {
        return new self('Task type name must not be empty.');
    }

    public static function invalidColor(string $color): self
    {
        return new self("Color must match #RRGGBB, {$color} given.");
    }
}
