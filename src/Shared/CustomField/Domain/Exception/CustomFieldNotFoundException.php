<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Exception;

use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class CustomFieldNotFoundException extends \RuntimeException
{
    public static function forId(CustomFieldEntityType $entityType, int $id): self
    {
        return new self("{$entityType->label()} {$id} not found.");
    }

    public static function forCode(CustomFieldEntityType $entityType, string $code): self
    {
        return new self("{$entityType->label()} \"{$code}\" not found.");
    }
}
