<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\EmploymentContract;
use App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleEmploymentContractRepository extends AbstractCycleRepository implements EmploymentContractRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return EmploymentContract::class;
    }

    public function findById(int $id): ?EmploymentContract
    {
        $entity = $this->repository()->findByPK($id);
        return $entity instanceof EmploymentContract ? $entity : null;
    }

    public function findForEmployee(int $employeeId): array
    {
        /** @var list<EmploymentContract> $items */
        $items = iterator_to_array(
            $this->repository()->select()->where('employee_id', $employeeId)->orderBy('id', 'ASC')->fetchAll(),
            false,
        );
        return $items;
    }

    public function findForEmployeeAndId(int $employeeId, int $id): ?EmploymentContract
    {
        $entity = $this->repository()->findOne(['id' => $id, 'employeeId' => $employeeId]);
        return $entity instanceof EmploymentContract ? $entity : null;
    }

    public function findActiveMain(int $employeeId, ?int $exceptId = null): ?EmploymentContract
    {
        $select = $this->repository()->select()
            ->where('employee_id', $employeeId)
            ->andWhere('type', 'main')
            ->andWhere('status', 'active')
            ->orderBy('id', 'ASC');
        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }
        $entity = $select->fetchOne();
        return $entity instanceof EmploymentContract ? $entity : null;
    }

    public function findActiveEndingBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<EmploymentContract> $contracts */
        $contracts = iterator_to_array(
            $this->repository()
                ->select()
                ->where('status', 'active')
                ->andWhere('end_date', '!=', null)
                ->andWhere('end_date', '>=', $from->format('Y-m-d'))
                ->andWhere('end_date', '<=', $to->format('Y-m-d'))
                ->orderBy('end_date', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $contracts;
    }

    public function save(EmploymentContract $contract): void
    {
        $this->persist($contract);
    }

    public function delete(EmploymentContract $contract): void
    {
        $this->deleteEntity($contract);
    }

    public function deleteAllForEmployee(int $employeeId): void
    {
        foreach ($this->findForEmployee($employeeId) as $contract) {
            $this->deleteEntity($contract);
        }
    }
}
