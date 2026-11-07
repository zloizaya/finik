<?php

declare(strict_types=1);

namespace App\Module\Department\Infrastructure\Repository;

use App\Module\Department\Domain\Entity\Department;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select\QueryBuilder;

final class CycleDepartmentRepository extends AbstractCycleRepository implements DepartmentRepositoryInterface
{
    protected function entityClass(): string
    {
        return Department::class;
    }

    public function findById(int $id): ?Department
    {
        /** @var Department|null $department */
        $department = $this->repository()->select()
            ->where('id', $id)
            ->where('deletedAt', null)
            ->fetchOne();

        return $department;
    }

    public function findWithDeleted(int $id): ?Department
    {
        /** @var Department|null $department */
        $department = $this->repository()->select()->where('id', $id)->fetchOne();

        return $department;
    }

    public function findAll(?int $legalEntityId = null, bool $includeDeleted = false): array
    {
        $select = $this->repository()->select();
        if (!$includeDeleted) {
            $select = $select->where('deletedAt', null);
        }
        if ($legalEntityId !== null) {
            $select = $select->where('legalEntityId', $legalEntityId);
        }

        /** @var list<Department> $items */
        $items = iterator_to_array($select->orderBy(['name' => 'ASC', 'id' => 'ASC'])->fetchAll(), false);

        return $items;
    }

    public function findPage(
        PaginationParams $params,
        ?int $legalEntityId = null,
        ?bool $isActive = null,
        ?string $search = null,
    ): PaginatedResult {
        $select = $this->repository()->select()->where('deletedAt', null);
        if ($legalEntityId !== null) {
            $select = $select->where('legalEntityId', $legalEntityId);
        }
        if ($isActive !== null) {
            $select = $select->where('isActive', $isActive);
        }
        if ($search !== null && $search !== '') {
            $term = '%' . $search . '%';
            $select = $select->where(static function (QueryBuilder $query) use ($term): void {
                $query->where('name', 'like', $term);
            });
        }

        /** @var PaginatedResult<Department> $result */
        $result = $this->paginate($select, ['name' => 'ASC', 'id' => 'ASC'], $params);

        return $result;
    }

    public function findByNameAndScope(string $name, ?int $legalEntityId): ?Department
    {
        $items = $this->findAll($legalEntityId);
        $needle = mb_strtolower(trim($name));
        foreach ($items as $item) {
            if (mb_strtolower($item->getName()) === $needle) {
                return $item;
            }
        }

        return null;
    }

    public function findByCodeAndScope(string $code, ?int $legalEntityId): ?Department
    {
        $items = $this->findAll($legalEntityId);
        $needle = mb_strtolower(trim($code));
        foreach ($items as $item) {
            $itemCode = $item->getCode();
            if ($itemCode !== null && mb_strtolower($itemCode) === $needle) {
                return $item;
            }
        }

        return null;
    }

    public function save(Department $department): void
    {
        $this->persist($department);
    }

    public function delete(Department $department): void
    {
        $department->markDeleted();
        $this->persist($department);
    }
}
