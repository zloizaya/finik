<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DocumentNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Document with id {$id} not found.");
    }
}
