<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TransactionTemplateAccessDeniedException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Access to transaction template {$id} is denied.");
    }
}
