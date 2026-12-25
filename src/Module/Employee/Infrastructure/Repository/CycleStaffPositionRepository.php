<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\StaffPosition;
use App\Module\Employee\Domain\Repository\StaffPositionRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleStaffPositionRepository extends AbstractCycleRepository implements StaffPositionRepositoryInterface
{
    protected function entityClass(): string
    {
        return StaffPosition::class;
    }

    public function findById(int $id): ?StaffPosition
    {
        $position = $this->repository()->findByPK($id);

        return $position instanceof StaffPosition ? $position : null;
    }

    public function findByCode(string $code): ?StaffPosition
    {
        $position = $this->repository()->findOne(['code' => $code]);

        return $position instanceof StaffPosition ? $position : null;
    }

    public function findAll(bool $activeOnly = false, ?int $departmentId = null): array
    {
        $select = $this->repository()->select();
        if ($activeOnly) {
            $select->where('status', 'active');
        }
        if ($departmentId !== null) {
            $select->andWhere('department_id', $departmentId);
        }
        $select->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC');

        return iterator_to_array($select->fetchAll(), false);
    }


    public function save(StaffPosition $position): void
    {
        $this->persist($position);
    }

    public function delete(StaffPosition $position): void
    {
        $this->deleteEntity($position);
    }
}
