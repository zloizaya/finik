<?php

declare(strict_types=1);

namespace App\Module\Article\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class ArticleNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Article {$id} not found.");
    }
}
