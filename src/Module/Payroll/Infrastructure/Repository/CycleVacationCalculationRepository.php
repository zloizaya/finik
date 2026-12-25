<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\VacationCalculation;
use App\Module\Payroll\Domain\Repository\VacationCalculationRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleVacationCalculationRepository extends AbstractCycleRepository implements VacationCalculationRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return VacationCalculation::class;
    }

    public function findById(int $id): ?VacationCalculation
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof VacationCalculation ? $entity : null;
    }

    public function findAll(): array
    {
        $select = $this->repository()->select()->orderBy('id', 'ASC');
        /** @var list<VacationCalculation> $items */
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
        /** @var Select<VacationCalculation> $select */
        $select = $this->repository()->select();
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($from !== null) {
            $select->andWhere('end_date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('start_date', '<=', $to);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function findOverlapping(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $excludeId = null,
        ?bool $activeOnly = null,
    ): array {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('start_date', '<=', $to)
            ->andWhere('end_date', '>=', $from)
            ->orderBy('id', 'ASC');
        if ($activeOnly === true) {
            $select->andWhere('status', '!=', 'cancelled');
        }
        if ($excludeId !== null) {
            $select->andWhere('id', '!=', $excludeId);
        }
        /** @var list<VacationCalculation> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function findApprovedOverlapping(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $excludeId = null,
    ): array {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('status', 'in', ['approved', 'paid'])
            ->andWhere('start_date', '<=', $to)
            ->andWhere('end_date', '>=', $from)
            ->orderBy('id', 'ASC');
        if ($excludeId !== null) {
            $select->andWhere('id', '!=', $excludeId);
        }
        /** @var list<VacationCalculation> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function findApprovedForYear(int $employeeId, int $year, ?int $excludeId = null): array
    {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('status', 'in', ['approved', 'paid'])
            ->andWhere('start_date', '<=', new DateTimeImmutable(sprintf('%04d-12-31', $year)))
            ->andWhere('end_date', '>=', new DateTimeImmutable(sprintf('%04d-01-01', $year)))
            ->orderBy('id', 'ASC');
        if ($excludeId !== null) {
            $select->andWhere('id', '!=', $excludeId);
        }
        /** @var list<VacationCalculation> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(VacationCalculation $calculation): void
    {
        $this->persist($calculation);
    }

    public function delete(VacationCalculation $calculation): void
    {
        $this->deleteEntity($calculation);
    }

    public function findByEmployeeForUpdate(int $employeeId): array
    {
        /** @var list<VacationCalculation> $items */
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
