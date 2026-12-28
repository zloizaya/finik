<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Service;

use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface TaxProfileServiceInterface
{
    /** @return PaginatedResult<TaxProfile> */
    public function list(
        PaginationParams $pagination,
        string $search = '',
        ?string $regime = null,
        ?string $status = null,
        ?int $legalEntityId = null,
        string $sort = 'name',
        string $order = 'asc',
    ): PaginatedResult;

    public function findById(int $id): TaxProfile;

    /** @param array<string, mixed> $data */
    public function create(array $data): TaxProfile;

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): TaxProfile;

    public function archive(int $id): TaxProfile;

    public function restore(int $id): TaxProfile;

    public function delete(int $id): void;

    /** @return array{profileId: int, regime: string, created: int, activated: int, skipped: int} */
    public function generateRules(int $id): array;
}
