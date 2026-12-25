<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\EmployeeHistory;
use App\Module\Employee\Domain\Repository\EmployeeHistoryRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;

final class CycleEmployeeHistoryRepository extends AbstractCycleRepository implements EmployeeHistoryRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return EmployeeHistory::class;
    }

    public function findForEmployee(int $employeeId): array
    {
        /** @var list<EmployeeHistory> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('employee_id', $employeeId)->orderBy('id', 'ASC')->fetchAll(),
            false,
        );
        return $items;
    }

    public function save(EmployeeHistory $history): void
    {
        $this->persist($history);
    }

    public function deleteAllForEmployee(int $employeeId): void
    {
        foreach ($this->findForEmployee($employeeId) as $history) {
            $this->deleteEntity($history);
        }
    }
}
