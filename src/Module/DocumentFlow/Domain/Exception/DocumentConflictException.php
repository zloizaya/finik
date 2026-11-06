<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DocumentConflictException extends \RuntimeException
{
    public static function duplicateNumber(string $number): self
    {
        return new self("Document with number {$number} already exists for this counterparty.");
    }

    public static function hasAttachments(int $id): self
    {
        return new self("Document {$id} has attachments and cannot be deleted.");
    }

    public static function alreadyArchived(int $id): self
    {
        return new self("Document {$id} is already archived.");
    }

    public static function notArchived(int $id): self
    {
        return new self("Document {$id} is not archived.");
    }

    public static function alreadyDeleted(int $id): self
    {
        return new self("Document {$id} is already deleted.");
    }
}
