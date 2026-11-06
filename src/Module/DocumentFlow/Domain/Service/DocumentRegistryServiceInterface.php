<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Service;

use App\Shared\Api\Pagination\PaginatedResult;

interface DocumentRegistryServiceInterface
{
    /**
     * @param array<string, mixed> $filters
     * @return PaginatedResult<\App\Module\DocumentFlow\Domain\Entity\Document>
     */
    public function search(array $filters, int $page = 1, int $perPage = 50): PaginatedResult;

    /** @param list<int> $ids */
    public function archiveBulk(array $ids, string $reason, ?int $actorId = null): array;
}
