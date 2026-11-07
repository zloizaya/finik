<?php

declare(strict_types=1);

namespace App\Module\Department\Domain\Service;

use App\Module\Department\Domain\Entity\Department;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface DepartmentServiceInterface
{
    public function create(array $data): Department;

    public function update(int $id, array $data): Department;

    public function delete(int $id): void;

    public function restore(int $id): Department;

    public function findById(int $id): Department;

    /**
     * @return PaginatedResult<Department>
     */
    public function findPage(
        PaginationParams $params,
        ?int $legalEntityId = null,
        ?bool $isActive = null,
        ?string $search = null,
    ): PaginatedResult;

    /**
     * Плоское дерево: элементы с parentId, отсортированные по имени.
     * Дети удалённого родителя возвращаются с parentId = null.
     *
     * @return list<Department>
     */
    public function listTree(?int $legalEntityId = null): array;
}
