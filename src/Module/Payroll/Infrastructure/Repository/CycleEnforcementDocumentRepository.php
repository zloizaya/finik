<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\EnforcementDocument;
use App\Module\Payroll\Domain\Repository\EnforcementDocumentRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleEnforcementDocumentRepository extends AbstractCycleRepository implements EnforcementDocumentRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return EnforcementDocument::class;
    }

    public function findById(int $id): ?EnforcementDocument
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof EnforcementDocument ? $entity : null;
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?string $kind = null,
    ): PaginatedResult {
        /** @var Select<EnforcementDocument> $select */
        $select = $this->repository()->select();
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($kind !== null) {
            $select->andWhere('kind', $kind);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function findActiveForEmployee(int $employeeId, DateTimeImmutable $date): array
    {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('status', 'active')
            ->andWhere('period_start', '<=', $date)
            ->andWhere('id', '>', 0)
            ->orderBy('priority', 'ASC')
            ->orderBy('id', 'ASC');
        // period_end nullable: выбираем только NULL или >= date вторым запросом.
        /** @var list<EnforcementDocument> $candidates */
        $candidates = iterator_to_array($select->fetchAll(), false);
        $result = [];
        foreach ($candidates as $candidate) {
            $end = $candidate->getPeriodEnd();
            if ($end === null || $end >= $date->setTime(0, 0, 0)) {
                $result[] = $candidate;
            }
        }

        return $result;
    }

    public function save(EnforcementDocument $document): void
    {
        $this->persist($document);
    }

    public function delete(EnforcementDocument $document): void
    {
        $this->deleteEntity($document);
    }
}
