<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Service;

use DateTimeImmutable;

interface EmployeeHistoryServiceInterface
{
    /** @param array<string, mixed>|null $from @param array<string, mixed>|null $to */
    public function record(
        int $employeeId,
        string $eventType,
        DateTimeImmutable $eventDate,
        ?array $from = null,
        ?array $to = null,
        ?int $orderId = null,
        ?int $authorUserId = null,
    ): void;

    public function findForEmployee(int $employeeId): array;
}
