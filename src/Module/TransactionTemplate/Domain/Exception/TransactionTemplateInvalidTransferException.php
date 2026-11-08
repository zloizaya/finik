<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TransactionTemplateInvalidTransferException extends \RuntimeException
{
    public static function invalidField(string $field): self
    {
        return new self("Invalid transaction template field: {$field}.");
    }
}
