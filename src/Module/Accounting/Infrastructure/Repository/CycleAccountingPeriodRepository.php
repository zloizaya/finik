<?php

declare(strict_types=1);

namespace App\Module\Accounting\Infrastructure\Repository;

use App\Module\Accounting\Domain\Entity\AccountingPeriod;
use App\Module\Accounting\Domain\Repository\AccountingPeriodRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

/**
 * Cycle ORM-репозиторий учётных периодов. Порядок — хронологический
 * по `period` (уникален), чтобы периоды в интерфейсе шли по календарю.
 */
final class CycleAccountingPeriodRepository extends AbstractCycleRepository implements AccountingPeriodRepositoryInterface
{
    protected function entityClass(): string
    {
        return AccountingPeriod::class;
    }

    public function findById(int $id): ?AccountingPeriod
    {
        $period = $this->repository()->findByPK($id);

        return $period instanceof AccountingPeriod ? $period : null;
    }

    public function findByPeriod(string $period): ?AccountingPeriod
    {
        $entity = $this->repository()
            ->select()
            ->where('period', $period)
            ->fetchOne();

        return $entity instanceof AccountingPeriod ? $entity : null;
    }

    public function findAll(): array
    {
        /** @var list<AccountingPeriod> $periods */
        $periods = iterator_to_array(
            $this->repository()
                ->select()
                ->orderBy('period', 'ASC')
                ->fetchAll(),
            false,
        );

        return $periods;
    }

    public function existsByPeriod(string $period): bool
    {
        return $this->repository()
            ->select()
            ->where('period', $period)
            ->count() > 0;
    }

    public function save(AccountingPeriod $period): void
    {
        $this->persist($period);
    }
}
