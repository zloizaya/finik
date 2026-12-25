<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\HrOrder;
use App\Module\Employee\Domain\Repository\HrOrderRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;

final class CycleHrOrderRepository extends AbstractCycleRepository implements HrOrderRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return HrOrder::class;
    }

    public function findById(int $id): ?HrOrder
    {
        $entity = $this->repository()->findByPK($id);
        return $entity instanceof HrOrder ? $entity : null;
    }

    public function findPage(PaginationParams $params, ?string $type = null, ?string $status = null, ?int $employeeId = null): PaginatedResult
    {
        $select = $this->repository()->select();
        if ($type !== null) {
            $select->andWhere('type', $type);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function findByEmployee(int $employeeId): array
    {
        /** @var list<HrOrder> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('employee_id', $employeeId)->orderBy('id', 'ASC')->fetchAll(),
            false,
        );
        return $items;
    }

    public function save(HrOrder $order): void
    {
        $this->persist($order);
    }

    public function delete(HrOrder $order): void
    {
        $this->deleteEntity($order);
    }
}
