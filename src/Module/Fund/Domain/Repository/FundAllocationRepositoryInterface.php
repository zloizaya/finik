<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Repository;

use App\Module\Fund\Domain\Entity\FundAllocation;
use DateTimeImmutable;

interface FundAllocationRepositoryInterface
{
    public function findById(int $id): ?FundAllocation;

    /**
     * @return list<FundAllocation>
     */
    public function findByFund(
        int $fundId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array;

    public function save(FundAllocation $allocation): void;

    public function delete(FundAllocation $allocation): void;
}
