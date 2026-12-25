<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\EnforcementWithholding;
use App\Module\Payroll\Domain\Repository\EnforcementWithholdingRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleEnforcementWithholdingRepository extends AbstractCycleRepository implements EnforcementWithholdingRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return EnforcementWithholding::class;
    }

    public function findById(int $id): ?EnforcementWithholding
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof EnforcementWithholding ? $entity : null;
    }

    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?int $documentId = null,
        ?string $status = null,
        ?string $sourceType = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        /** @var Select<EnforcementWithholding> $select */
        $select = $this->repository()->select();
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($documentId !== null) {
            $select->andWhere('document_id', $documentId);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($sourceType !== null) {
            $select->andWhere('source_type', $sourceType);
        }
        if ($from !== null) {
            $select->andWhere('accrual_date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('accrual_date', '<=', $to);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function findBySource(string $sourceType, int $sourceId): array
    {
        $select = $this->repository()
            ->select()
            ->where('source_type', $sourceType)
            ->andWhere('source_id', $sourceId)
            ->orderBy('id', 'ASC');
        /** @var list<EnforcementWithholding> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function findLatestActiveForDocument(int $documentId): ?EnforcementWithholding
    {
        $select = $this->repository()
            ->select()
            ->where('document_id', $documentId)
            ->andWhere('status', '!=', 'cancelled')
            ->orderBy('id', 'DESC')
            ->limit(1);
        $entity = $select->fetchOne();

        return $entity instanceof EnforcementWithholding ? $entity : null;
    }

    public function findForRegister(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $select = $this->repository()
            ->select()
            ->where('accrual_date', '>=', $from)
            ->andWhere('accrual_date', '<=', $to)
            ->orderBy('id', 'ASC');
        /** @var list<EnforcementWithholding> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(EnforcementWithholding $withholding): void
    {
        $this->persist($withholding);
    }

    public function delete(EnforcementWithholding $withholding): void
    {
        $this->deleteEntity($withholding);
    }

    public function deleteBySource(string $sourceType, int $sourceId): void
    {
        foreach ($this->findBySource($sourceType, $sourceId) as $item) {
            if ($item->getStatusEnum()->value === 'withheld') {
                $this->deleteEntity($item);
            }
        }
    }
}
