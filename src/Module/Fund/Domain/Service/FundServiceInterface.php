<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Service;

use App\Module\Fund\Domain\Entity\Fund;
use App\Module\Fund\Domain\Entity\FundAllocation;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface FundServiceInterface
{
    /**
     * @param array<string, mixed> $data
     */
    public function createFund(array $data): Fund;

    /**
     * @param array<string, mixed> $data
     */
    public function updateFund(int $id, array $data): Fund;

    /**
     * Мягкое удаление: фонд становится неактивным.
     */
    public function deleteFund(int $id): void;

    public function findById(int $id): Fund;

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

    public function allocate(
        int $fundId,
        int $amount,
        DateTimeImmutable $date,
        ?string $description,
        int $userId,
    ): FundAllocation;

    /**
     * @return list<FundAllocation>
     */
    public function listAllocations(
        int $fundId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array;

    public function deleteAllocation(int $fundId, int $allocationId): void;

    /**
     * @param list<int>|null $legalEntityFilter
     * @return array{
     *     asOf: string,
     *     baseCurrency: string,
     *     funds: list<array{
     *         id: int,
     *         name: string,
     *         currency: string,
     *         balance: int,
     *         balanceBase: int,
     *         targetAmount: int|null,
     *         progressPercent: int|null,
     *         walletId: int|null,
     *         legalEntityId: int|null,
     *         isActive: bool,
     *         sortOrder: int
     *     }>,
     *     totalAllocated: int,
     *     warnings: list<array<string, mixed>>
     * }
     */
    public function getBalances(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * @return array{
     *     asOf: string,
     *     baseCurrency: string,
     *     total: int,
     *     allocated: int,
     *     free: int,
     *     safetyRatioPermille: int,
     *     warnings: list<array<string, mixed>>
     * }
     */
    public function getFreeCash(DateTimeImmutable $asOf, ?string $baseCurrency = null): array;

    public function fundBalanceAtDate(int $fundId, DateTimeImmutable $asOf): int;
}
