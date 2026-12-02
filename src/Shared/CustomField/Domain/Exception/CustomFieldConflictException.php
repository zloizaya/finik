<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Exception;

use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class CustomFieldConflictException extends \RuntimeException
{
    public static function duplicateCode(CustomFieldEntityType $entityType, string $code): self
    {
        return new self("{$entityType->label()} with code \"{$code}\" already exists.");
    }

    public static function duplicateName(CustomFieldEntityType $entityType, string $name): self
    {
        return new self("{$entityType->label()} with name \"{$name}\" already exists.");
    }

    public static function typeChangeWithValues(
        CustomFieldEntityType $entityType,
        int $fieldId,
        int $usageCount,
    ): self {
        return new self(
            "{$entityType->label()} {$fieldId} cannot change type: "
            . "{$usageCount} {$entityType->recordsLabel()} already have values.",
        );
    }
}
