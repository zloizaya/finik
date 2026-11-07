<?php

declare(strict_types=1);

namespace App\Module\Fund\Infrastructure\Repository;

use App\Module\Fund\Domain\Entity\FundAllocation;
use App\Module\Fund\Domain\Repository\FundAllocationRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleFundAllocationRepository extends AbstractCycleRepository implements FundAllocationRepositoryInterface
{
    protected function entityClass(): string
    {
        return FundAllocation::class;
    }

    public function findById(int $id): ?FundAllocation
    {
        /** @var FundAllocation|null $allocation */
        $allocation = $this->repository()->select()->where('id', $id)->fetchOne();

        return $allocation;
    }

    public function findByFund(
        int $fundId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array {
        $select = $this->repository()->select()->where('fundId', $fundId);

        if ($from !== null) {
            $select->where('date', '>=', $from);
        }

        if ($to !== null) {
            $select->where('date', '<=', $to);
        }

        /** @var list<FundAllocation> $items */
        $items = iterator_to_array(
            $select->orderBy(['date' => 'ASC', 'id' => 'ASC'])->fetchAll(),
            false,
        );

        return $items;
    }

    public function save(FundAllocation $allocation): void
    {
        $this->persist($allocation);
    }

    public function delete(FundAllocation $allocation): void
    {
        $this->deleteEntity($allocation);
    }
}
