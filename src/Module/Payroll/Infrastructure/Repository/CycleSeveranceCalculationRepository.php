<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\SeveranceCalculation;
use App\Module\Payroll\Domain\Repository\SeveranceCalculationRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

final class CycleSeveranceCalculationRepository extends AbstractCycleRepository implements SeveranceCalculationRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return SeveranceCalculation::class;
    }

    public function findById(int $id): ?SeveranceCalculation
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof SeveranceCalculation ? $entity : null;
    }

    public function findAll(): array
    {
        $select = $this->repository()->select()->orderBy('id', 'ASC');
        /** @var list<SeveranceCalculation> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        /** @var Select<SeveranceCalculation> $select */
        $select = $this->repository()->select();
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($from !== null) {
            $select->andWhere('termination_date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('termination_date', '<=', $to);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function save(SeveranceCalculation $calculation): void
    {
        $this->persist($calculation);
    }

    public function delete(SeveranceCalculation $calculation): void
    {
        $this->deleteEntity($calculation);
    }

    public function findByEmployeeForUpdate(int $employeeId): array
    {
        /** @var list<SeveranceCalculation> $items */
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
