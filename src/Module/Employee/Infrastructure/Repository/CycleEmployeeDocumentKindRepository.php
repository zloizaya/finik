<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\EmployeeDocumentKind;
use App\Module\Employee\Domain\Repository\EmployeeDocumentKindRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleEmployeeDocumentKindRepository extends AbstractCycleRepository implements EmployeeDocumentKindRepositoryInterface
{
    protected function entityClass(): string
    {
        return EmployeeDocumentKind::class;
    }

    public function findById(int $id): ?EmployeeDocumentKind
    {
        $kind = $this->repository()->findByPK($id);

        return $kind instanceof EmployeeDocumentKind ? $kind : null;
    }

    public function findByCode(string $code): ?EmployeeDocumentKind
    {
        $kind = $this->repository()->findOne(['code' => $code]);

        return $kind instanceof EmployeeDocumentKind ? $kind : null;
    }

    public function findAll(bool $activeOnly = false): array
    {
        $select = $this->repository()->select();
        if ($activeOnly) {
            $select->andWhere('is_active', true);
        }

        /** @var list<EmployeeDocumentKind> $kinds */
        $kinds = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $kinds;
    }

    public function save(EmployeeDocumentKind $kind): void
    {
        $this->persist($kind);
    }
}
