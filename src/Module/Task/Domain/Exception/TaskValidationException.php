<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaskValidationException extends \InvalidArgumentException
{
    public static function invalidField(string $field): self { return new self("Invalid field: {$field}."); }
    public static function tooManyItems(int $max): self { return new self("No more than {$max} tasks allowed."); }
}
