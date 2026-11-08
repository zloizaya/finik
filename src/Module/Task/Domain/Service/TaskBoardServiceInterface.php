<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Service;

interface TaskBoardServiceInterface
{
    /** @param array<string, mixed> $filters */
    public function board(array $filters = []): array;
}
