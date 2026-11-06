<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Service;

interface TaskControlServiceInterface
{
    public function overdueReport(?string $asOf = null): array;
    public function staleTasksReport(int $days = 7): array;
    public function dueSoon(int $days = 3, ?string $asOf = null): array;
}
