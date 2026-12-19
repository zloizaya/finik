<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\EmployeeDocument;
use App\Module\Employee\Domain\Repository\EmployeeDocumentRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleEmployeeDocumentRepository extends AbstractCycleRepository implements EmployeeDocumentRepositoryInterface
{
    protected function entityClass(): string
    {
        return EmployeeDocument::class;
    }

    public function findById(int $id): ?EmployeeDocument
    {
        $document = $this->repository()->findByPK($id);

        return $document instanceof EmployeeDocument ? $document : null;
    }

    public function findForEmployee(int $employeeId, int $documentId): ?EmployeeDocument
    {
        $document = $this->repository()->findOne(['id' => $documentId, 'employeeId' => $employeeId]);

        return $document instanceof EmployeeDocument ? $document : null;
    }

    public function findByEmployee(int $employeeId, bool $activeOnly = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId);
        if ($activeOnly) {
            $select->andWhere('status', EmployeeDocument::STATUS_ACTIVE);
        }

        /** @var list<EmployeeDocument> $documents */
        $documents = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $documents;
    }

    public function findDuplicate(int $employeeId, int $kindId, string $number, ?int $exceptId = null): ?EmployeeDocument
    {
        $select = $this->repository()
            ->select()
            ->where('employee_id', $employeeId)
            ->andWhere('kind_id', $kindId)
            ->andWhere('number', $number);
        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        $document = $select->fetchOne();

        return $document instanceof EmployeeDocument ? $document : null;
    }

    public function findExpiring(DateTimeImmutable $until): array
    {
        /** @var list<EmployeeDocument> $documents */
        $documents = iterator_to_array(
            $this->repository()
                ->select()
                ->where('status', EmployeeDocument::STATUS_ACTIVE)
                ->andWhere('expires_at', '!=', null)
                ->andWhere('expires_at', '<=', $until->format('Y-m-d'))
                ->orderBy('expires_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $documents;
    }

    public function findExpiringBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<EmployeeDocument> $documents */
        $documents = iterator_to_array(
            $this->repository()
                ->select()
                ->where('status', EmployeeDocument::STATUS_ACTIVE)
                ->andWhere('expires_at', '!=', null)
                ->andWhere('expires_at', '>=', $from->format('Y-m-d'))
                ->andWhere('expires_at', '<=', $to->format('Y-m-d'))
                ->orderBy('expires_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $documents;
    }

    public function save(EmployeeDocument $document): void
    {
        $this->persist($document);
    }

    public function delete(EmployeeDocument $document): void
    {
        $this->deleteEntity($document);
    }
}
