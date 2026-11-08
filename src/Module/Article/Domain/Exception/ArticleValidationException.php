<?php

declare(strict_types=1);

namespace App\Module\Article\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class ArticleValidationException extends \RuntimeException
{
    public static function invalidField(string $field): self
    {
        return new self("Invalid article field: {$field}.");
    }

    public static function categoryTypeMismatch(): self
    {
        return new self('Category type does not match article type.');
    }
}
