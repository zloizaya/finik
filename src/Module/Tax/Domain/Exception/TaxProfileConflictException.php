<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaxProfileConflictException extends \RuntimeException
{
    public static function inUse(int $id): self
    {
        return new self("Tax profile {$id} is used by calendar rules or obligations and cannot be deleted. Archive it instead.");
    }

    public static function archivedCannotGenerate(int $id): self
    {
        return new self("Archived tax profile {$id} cannot generate rules.");
    }
}
