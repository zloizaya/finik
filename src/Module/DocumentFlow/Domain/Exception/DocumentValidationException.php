<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DocumentValidationException extends \InvalidArgumentException
{
    public static function invalidField(string $field): self
    {
        return new self("Invalid document field: {$field}.");
    }

    /** @param list<string> $missing */
    public static function incomplete(array $missing): self
    {
        return new self('Document is incomplete: ' . implode(', ', $missing) . '.');
    }

    public static function tooManyItems(int $max): self
    {
        return new self("No more than {$max} documents allowed per request.");
    }
}
