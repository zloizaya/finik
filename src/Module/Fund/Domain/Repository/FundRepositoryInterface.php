<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Repository;

use App\Module\Fund\Domain\Entity\Fund;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface FundRepositoryInterface
{
    public function findById(int $id): ?Fund;

    /**
     * @param list<int>|null $legalEntityFilter
     * @return list<Fund>
     */
    public function findAll(?bool $isActive = null, ?array $legalEntityFilter = null): array;

    /**
     * @param list<int>|null $legalEntityFilter
     * @return PaginatedResult<Fund>
     */
    public function findPage(
        PaginationParams $params,
        ?bool $isActive = null,
        ?array $legalEntityFilter = null,
    ): PaginatedResult;

    public function findByNameAndScope(string $name, ?int $legalEntityId): ?Fund;

    public function save(Fund $fund): void;

    /**
     * Суммы распределений по фондам на дату включительно: fund_id => total.
     *
     * @param list<int>|null $legalEntityFilter
     * @return array<int, int>
     */
    public function aggregateBalancesByFund(
        ?DateTimeImmutable $asOf,
        ?array $legalEntityFilter = null,
    ): array;
}
