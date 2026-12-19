<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\StaffUnit;
use App\Module\Employee\Domain\Repository\StaffUnitRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleStaffUnitRepository extends AbstractCycleRepository implements StaffUnitRepositoryInterface
{
    protected function entityClass(): string
    {
        return StaffUnit::class;
    }

    public function findById(int $id): ?StaffUnit
    {
        $unit = $this->repository()->findByPK($id);

        return $unit instanceof StaffUnit ? $unit : null;
    }

    public function findAll(?int $positionId = null, ?int $employeeId = null, bool $activeOnly = false): array
    {
        $select = $this->repository()->select();
        if ($positionId !== null) {
            $select->where('position_id', $positionId);
        }
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($activeOnly) {
            $select->andWhere('end_date', null);
        }
        $select->orderBy('id', 'ASC');

        return iterator_to_array($select->fetchAll(), false);
    }

    public function findActiveByEmployee(int $employeeId, ?int $exceptId = null): ?StaffUnit
    {
        $select = $this->repository()->select()
            ->where('employee_id', $employeeId)
            ->andWhere('end_date', null);
        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }
        $unit = $select->fetchOne();

        return $unit instanceof StaffUnit ? $unit : null;
    }

    public function countByPosition(int $positionId): int
    {
        return $this->repository()->select()->where('position_id', $positionId)->count();
    }

    public function save(StaffUnit $unit): void
    {
        $this->persist($unit);
    }

    public function delete(StaffUnit $unit): void
    {
        $this->deleteEntity($unit);
    }
}
