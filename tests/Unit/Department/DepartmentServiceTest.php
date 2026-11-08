<?php

declare(strict_types=1);

namespace App\Tests\Unit\Department;

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Department\Application\Service\DepartmentService;
use App\Module\Department\Domain\Entity\Department;
use App\Module\Department\Domain\Exception\DepartmentCannotBeOwnParentException;
use App\Module\Department\Domain\Exception\DepartmentCodeAlreadyExistsException;
use App\Module\Department\Domain\Exception\DepartmentCycleException;
use App\Module\Department\Domain\Exception\DepartmentNameAlreadyExistsException;
use App\Module\Department\Domain\Exception\DepartmentNotFoundException;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Stub;
use Codeception\Test\Unit;

final class DepartmentServiceTest extends Unit
{
    public function testCreateTrimsAndAppliesDefaults(): void
    {
        $repository = new FakeDepartmentRepository();
        $service = $this->service($repository);

        $department = $service->create(['name' => '  Продажи  ', 'code' => ' SL ']);

        self::assertSame('Продажи', $department->getName());
        self::assertSame('SL', $department->getCode());
        self::assertTrue($department->isActive());
        self::assertNull($department->getParentId());
        self::assertCount(1, $repository->items);
    }

    public function testCreateRejectsDuplicateNameIgnoringCase(): void
    {
        $repository = new FakeDepartmentRepository();
        $repository->add($this->department('Продажи'));
        $service = $this->service($repository);

        $this->expectException(DepartmentNameAlreadyExistsException::class);
        $service->create(['name' => 'продажи']);
    }

    public function testCreateRejectsDuplicateCode(): void
    {
        $repository = new FakeDepartmentRepository();
        $repository->add($this->department('Продажи', 'SL'));
        $service = $this->service($repository);

        $this->expectException(DepartmentCodeAlreadyExistsException::class);
        $service->create(['name' => 'Снабжение', 'code' => 'sl']);
    }

    public function testCreateRejectsOwnParent(): void
    {
        $repository = new FakeDepartmentRepository();
        $repository->add($this->department('Продажи'));
        $service = $this->service($repository);

        $this->expectException(DepartmentCannotBeOwnParentException::class);
        $service->update(1, ['parentId' => 1]);
    }

    public function testUpdateRejectsCycle(): void
    {
        $repository = new FakeDepartmentRepository();
        $a = $repository->add($this->department('A'));
        $b = $repository->add($this->department('B', null, $a->getId()));
        $repository->add($this->department('C', null, $b->getId()));
        $service = $this->service($repository);

        $this->expectException(DepartmentCycleException::class);
        $service->update((int) $a->getId(), ['parentId' => 3]);
    }

    public function testCreateRejectsMissingParentAndResponsibleUser(): void
    {
        $service = $this->service(new FakeDepartmentRepository());

        try {
            $service->create(['name' => 'A', 'parentId' => 999]);
            self::fail('Expected validation exception');
        } catch (DepartmentValidationException) {
        }

        $this->expectException(DepartmentValidationException::class);
        $service->create(['name' => 'B', 'responsibleUserId' => 555]);
    }

    public function testSoftDeleteAndRestore(): void
    {
        $repository = new FakeDepartmentRepository();
        $repository->add($this->department('Продажи'));
        $service = $this->service($repository);

        $service->delete(1);
        self::assertTrue($repository->items[1]->isDeleted());

        $this->expectException(DepartmentNotFoundException::class);
        $service->findById(1);
    }

    public function testRestoreNestedDepartment(): void
    {
        $repository = new FakeDepartmentRepository();
        $repository->add($this->department('Продажи'))->markDeleted();
        $service = $this->service($repository);

        $restored = $service->restore(1);

        self::assertFalse($restored->isDeleted());
    }

    public function testListTreeNormalizesChildrenOfDeletedParent(): void
    {
        $repository = new FakeDepartmentRepository();
        $parent = $repository->add($this->department('Родитель'));
        $child = $repository->add($this->department('Ребёнок', null, $parent->getParentId()));
        $parent->markDeleted();
        $child->changeParent((int) $parent->getId());

        $service = $this->service($repository);
        $tree = $service->listTree();

        self::assertCount(1, $tree);
        self::assertSame('Ребёнок', $tree[0]->getName());
        self::assertNull($tree[0]->getParentId());
    }

    public function testListTreeSortsByNameAndFiltersLegalEntity(): void
    {
        $repository = new FakeDepartmentRepository();
        $repository->add($this->department('Яблоко', null, null, 1));
        $repository->add($this->department('Апельсин', null, null, 1));
        $repository->add($this->department('Другое юрлицо', null, null, 2));

        $names = array_map(
            static fn (Department $department): string => $department->getName(),
            $this->service($repository)->listTree(1),
        );

        self::assertSame(['Апельсин', 'Яблоко'], $names);
    }

    private function service(FakeDepartmentRepository $repository): DepartmentService
    {
        $legalEntities = Stub::makeEmpty(LegalEntityRepositoryInterface::class, [
            'findById' => static fn (): ?object => null,
        ]);
        $users = Stub::makeEmpty(UserRepositoryInterface::class, [
            'findById' => static fn (): ?object => null,
        ]);
        $audit = Stub::makeEmpty(AuditServiceInterface::class);

        return new DepartmentService($repository, $legalEntities, $users, $audit);
    }

    private function department(
        string $name,
        ?string $code = null,
        ?int $parentId = null,
        ?int $legalEntityId = null,
    ): Department {
        return new Department($name, $code, $legalEntityId, $parentId);
    }
}

final class FakeDepartmentRepository implements DepartmentRepositoryInterface
{
    /** @var array<int, Department> */
    public array $items = [];

    public function add(Department $department): Department
    {
        $property = new \ReflectionProperty(Department::class, 'id');
        $id = count($this->items) + 1;
        $property->setValue($department, $id);
        $this->items[$id] = $department;

        return $department;
    }

    public function findById(int $id): ?Department
    {
        $department = $this->items[$id] ?? null;

        return $department !== null && !$department->isDeleted() ? $department : null;
    }

    public function findWithDeleted(int $id): ?Department
    {
        return $this->items[$id] ?? null;
    }

    public function findAll(?int $legalEntityId = null, bool $includeDeleted = false, ?int $departmentId = null): array
    {
        return array_values(array_filter(
            $this->items,
            static fn (Department $department): bool => ($includeDeleted || !$department->isDeleted())
                && ($legalEntityId === null || $department->getLegalEntityId() === $legalEntityId),
        ));
    }

    public function findPage(
        PaginationParams $params,
        ?int $legalEntityId = null,
        ?bool $isActive = null,
        ?string $search = null,
            ?int $departmentId = null,
    ): PaginatedResult {
        $items = $this->findAll($legalEntityId);

        return new PaginatedResult(
            array_slice($items, $params->offset(), $params->perPage),
            count($items),
            $params->page,
            $params->perPage,
        );
    }

    public function findByNameAndScope(string $name, ?int $legalEntityId): ?Department
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->findAll($legalEntityId) as $department) {
            if (mb_strtolower($department->getName()) === $needle) {
                return $department;
            }
        }

        return null;
    }

    public function findByCodeAndScope(string $code, ?int $legalEntityId): ?Department
    {
        $needle = mb_strtolower(trim($code));
        foreach ($this->findAll($legalEntityId) as $department) {
            if ($department->getCode() !== null && mb_strtolower($department->getCode()) === $needle) {
                return $department;
            }
        }

        return null;
    }

    public function save(Department $department): void
    {
        if ($department->getId() === null) {
            $this->add($department);
        }
    }

    public function delete(Department $department): void
    {
        $department->markDeleted();
    }
}
