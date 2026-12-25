<?php

declare(strict_types=1);

namespace App\Tests\Unit\Employee;

use App\Module\Employee\Domain\ValueObject\EmployeeDocumentDatePolicy;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EmployeeDocumentDatePolicyTest extends TestCase
{
    public function testOptionalExpiryMayBeMissing(): void
    {
        EmployeeDocumentDatePolicy::assertExpiry(false, null, new DateTimeImmutable('2026-01-01'));

        $this->addToAssertionCount(1);
    }

    public function testRequiredExpiryRejectsNull(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('expiresAt: is required');

        EmployeeDocumentDatePolicy::assertExpiry(true, null, new DateTimeImmutable('2026-01-01'));
    }

    public function testExpiryInPastIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('expiresAt: must be in the future');

        EmployeeDocumentDatePolicy::assertExpiry(
            false,
            new DateTimeImmutable('2025-12-31'),
            new DateTimeImmutable('2026-01-01'),
        );
    }

    public function testTodayIsRejectedAsNotFuture(): void
    {
        $this->expectException(InvalidArgumentException::class);

        EmployeeDocumentDatePolicy::assertExpiry(
            false,
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-01'),
        );
    }

    public function testFutureExpiryIsAccepted(): void
    {
        $today = new DateTimeImmutable('2026-01-01');
        EmployeeDocumentDatePolicy::assertExpiry(
            true,
            new DateTimeImmutable('2026-01-02'),
            $today,
        );

        $this->addToAssertionCount(1);
    }
}
