<?php

declare(strict_types=1);

namespace App\Module\Article\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class ArticleNameAlreadyExistsException extends \RuntimeException
{
    public static function forName(string $name, string $type): self
    {
        return new self("Article '{$name}' with type {$type} already exists.");
    }
}
