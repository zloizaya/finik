<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class AccountingConflictException extends \RuntimeException
{
    public static function periodClosed(string $period): self
    {
        return new self("Accounting period {$period} is closed.");
    }

    public static function alreadyPosted(int $entryId): self
    {
        return new self("Accounting entry {$entryId} is already posted.");
    }

    public static function notDraft(int $entryId): self
    {
        return new self("Accounting entry {$entryId} is not a draft.");
    }

    public static function alreadyReversed(int $entryId): self
    {
        return new self("Accounting entry {$entryId} is already reversed.");
    }

    public static function accountInUse(int $accountId): self
    {
        return new self("Accounting account {$accountId} is used by entries or rules.");
    }

    public static function duplicatePeriod(string $period): self
    {
        return new self("Accounting period {$period} already exists.");
    }

    public static function duplicateAccountCode(string $code): self
    {
        return new self("Accounting account code {$code} already exists.");
    }

    public static function periodHasUnpostedEntries(string $period, int $count): self
    {
        return new self(
            "Accounting period {$period} has {$count} draft or failed entries and cannot be closed.",
        );
    }
}
