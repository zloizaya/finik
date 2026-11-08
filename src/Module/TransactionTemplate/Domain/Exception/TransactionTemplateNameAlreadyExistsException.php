<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TransactionTemplateNameAlreadyExistsException extends \RuntimeException
{
    public static function forName(string $name): self
    {
        return new self("Transaction template with name '{$name}' already exists.");
    }
}
