<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\ValueObject;

use DateTimeImmutable;
use InvalidArgumentException;

final class EmployeeDocumentDatePolicy
{
    public static function assertExpiry(
        bool $requiresExpiry,
        ?DateTimeImmutable $expiresAt,
        ?DateTimeImmutable $today = null,
        bool $checkFuture = true,
    ): void {
        if ($requiresExpiry && $expiresAt === null) {
            throw new InvalidArgumentException('expiresAt: is required for this document kind.');
        }

        if ($checkFuture && $expiresAt !== null && $expiresAt <= ($today ?? new DateTimeImmutable('today'))) {
            throw new InvalidArgumentException('expiresAt: must be in the future.');
        }
    }
}
