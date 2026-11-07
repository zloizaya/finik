<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TransactionTemplateNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Transaction template {$id} not found.");
    }
}
