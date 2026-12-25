<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\EmployeeBenefit;
use App\Module\Payroll\Domain\Repository\EmployeeBenefitRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

final class CycleEmployeeBenefitRepository extends AbstractCycleRepository implements EmployeeBenefitRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return EmployeeBenefit::class;
    }

    public function findById(int $id): ?EmployeeBenefit
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof EmployeeBenefit ? $entity : null;
    }

    public function findAll(): array
    {
        $select = $this->repository()->select()->orderBy('id', 'ASC');
        /** @var list<EmployeeBenefit> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $kind = null,
        ?string $status = null,
        ?string $mode = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        /** @var Select<EmployeeBenefit> $select */
        $select = $this->repository()->select();
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($kind !== null) {
            $select->andWhere('kind', $kind);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($mode !== null) {
            $select->andWhere('mode', $mode);
        }
        if ($from !== null) {
            $select->andWhere('start_date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('start_date', '<=', $to);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function save(EmployeeBenefit $benefit): void
    {
        $this->persist($benefit);
    }

    public function delete(EmployeeBenefit $benefit): void
    {
        $this->deleteEntity($benefit);
    }

    public function findByEmployeeForUpdate(int $employeeId): array
    {
        /** @var list<EmployeeBenefit> $items */
        $items = \iterator_to_array(
            $this->repository()
                ->select()
                ->where('employee_id', $employeeId)
                ->orderBy('id', 'ASC')
                ->forUpdate()
                ->fetchAll(),
            false,
        );

        return $items;
    }
}
