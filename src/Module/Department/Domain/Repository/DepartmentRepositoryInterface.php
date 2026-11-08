<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Repository;

use App\Module\Department\Domain\Entity\Department;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface DepartmentRepositoryInterface
{
    public function findById(int $id): ?Department;

    public function findWithDeleted(int $id): ?Department;

    /**
     * @return list<Department>
     */
    public function findAll(?int $legalEntityId = null, bool $includeDeleted = false): array;

    /**
     * @return PaginatedResult<Department>
     */
    public function findPage(
        PaginationParams $params,
        ?int $legalEntityId = null,
        ?bool $isActive = null,
        ?string $search = null,
    ): PaginatedResult;

    public function findByNameAndScope(string $name, ?int $legalEntityId): ?Department;

    public function findByCodeAndScope(string $code, ?int $legalEntityId): ?Department;

    public function save(Department $department): void;

    public function delete(Department $department): void;
}
