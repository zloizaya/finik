<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Repository;

use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface TaxProfileRepositoryInterface
{
    public function findById(int $id): ?TaxProfile;
    public function findAllActive(): array;
    /** Глобальный активный профиль (legal_entity_id IS NULL). */
    public function findActive(): ?TaxProfile;
    /** Активный профиль юрлица; null — глобальный профиль (для null). */
    public function findActiveForLegalEntity(?int $legalEntityId): ?TaxProfile;
    /** @return list<TaxProfile> */
    public function findActiveByScope(?int $legalEntityId): array;
    public function findFiltered(
        PaginationParams $pagination,
        string $search,
        ?string $regime,
        ?string $status,
        ?int $legalEntityId,
        string $sort,
        string $order,
    ): PaginatedResult;
    public function save(TaxProfile $taxProfile): void;
    public function delete(TaxProfile $taxProfile): void;
}
