<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Service;

interface TaskControlServiceInterface
{
    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function overdueReport(?string $asOf = null, ?int $visibleToUserId = null): array;

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function staleTasksReport(int $days = 7, ?int $visibleToUserId = null): array;

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function dueSoon(int $days = 3, ?string $asOf = null, ?int $visibleToUserId = null): array;
}
