<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\PayrollPayout;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CyclePayrollPayoutRepository extends AbstractCycleRepository implements PayrollPayoutRepositoryInterface
{
    protected function entityClass(): string
    {
        return PayrollPayout::class;
    }

    public function findBySource(string $sourceType, int $sourceId): array
    {
        /** @var list<PayrollPayout> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('source_type', $sourceType)
                ->andWhere('source_id', $sourceId)
                ->orderBy('paid_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findByEmployee(int $employeeId): array
    {
        /** @var list<PayrollPayout> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('employee_id', $employeeId)
                ->orderBy('paid_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findAll(): array
    {
        /** @var list<PayrollPayout> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->orderBy('employee_id', 'ASC')
                ->orderBy('paid_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function save(PayrollPayout $payout): void
    {
        $this->persist($payout);
    }
}
