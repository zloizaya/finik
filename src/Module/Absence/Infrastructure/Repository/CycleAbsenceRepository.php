<?php

declare(strict_types=1);

namespace App\Module\Absence\Infrastructure\Repository;

use App\Module\Absence\Domain\Entity\Absence;
use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleAbsenceRepository extends AbstractCycleRepository implements AbsenceRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return Absence::class;
    }

    public function findById(int $id): ?Absence
    {
        $absence = $this->repository()->findByPK($id);

        return $absence instanceof Absence && !$absence->isDeleted() ? $absence : null;
    }

    public function findOverlapping(
        int $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        ?int $exceptId = null,
    ): ?Absence {
        $select = $this->repository()
            ->select()
            ->where('deleted_at', null)
            ->andWhere('employee_id', $employeeId)
            ->andWhere('start_date', '<=', $endDate->format('Y-m-d'))
            ->andWhere('end_date', '>=', $startDate->format('Y-m-d'))
            ->orderBy('start_date', 'ASC')
            ->orderBy('id', 'ASC');

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        $absence = $select->fetchOne();

        return $absence instanceof Absence ? $absence : null;
    }

    public function findAll(array $filters = []): array
    {
        $select = $this->repository()
            ->select()
            ->where('deleted_at', null);

        $from = $filters['from'] ?? null;
        if ($from instanceof DateTimeImmutable) {
            $select->andWhere('end_date', '>=', $from->format('Y-m-d'));
        }

        $to = $filters['to'] ?? null;
        if ($to instanceof DateTimeImmutable) {
            $select->andWhere('start_date', '<=', $to->format('Y-m-d'));
        }

        $employeeId = $filters['employeeId'] ?? null;
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }

        $typeId = $filters['typeId'] ?? null;
        if ($typeId !== null) {
            $select->andWhere('type_id', $typeId);
        }

        /** @var list<Absence> $absences */
        $absences = iterator_to_array(
            $select
                ->orderBy('start_date', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $absences;
    }

    public function countByType(int $typeId): int
    {
        return $this->repository()
            ->select()
            ->where('type_id', $typeId)
            ->count();
    }

    public function save(Absence $absence): void
    {
        $this->persist($absence);
    }
}
