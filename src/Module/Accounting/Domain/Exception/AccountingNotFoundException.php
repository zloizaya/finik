<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class AccountingNotFoundException extends \RuntimeException
{
    public static function forAccount(int $id): self
    {
        return new self("Accounting account {$id} not found.");
    }

    public static function forAccountCode(string $code): self
    {
        return new self("Accounting account {$code} not found.");
    }

    public static function forEntry(int $id): self
    {
        return new self("Accounting entry {$id} not found.");
    }

    public static function forPeriod(int $id): self
    {
        return new self("Accounting period {$id} not found.");
    }

    public static function forPeriodCode(string $period): self
    {
        return new self("Accounting period {$period} not found.");
    }

    public static function forRule(int $id): self
    {
        return new self("Accounting rule {$id} not found.");
    }

    public static function forRuleEventType(string $eventType): self
    {
        return new self("Accounting rule for event {$eventType} not found.");
    }
}
