<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DealCustomFieldConflictException extends \RuntimeException
{
    public static function duplicateCode(string $code): self
    {
        return new self("Deal custom field with code \"{$code}\" already exists.");
    }

    public static function duplicateName(string $name): self
    {
        return new self("Deal custom field with name \"{$name}\" already exists.");
    }

    public static function typeChangeWithValues(int $fieldId, int $usageCount): self
    {
        return new self(
            "Deal custom field {$fieldId} cannot change type: {$usageCount} deals already have values.",
        );
    }
}
