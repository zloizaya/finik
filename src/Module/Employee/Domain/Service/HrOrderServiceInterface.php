<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Service;

use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface HrOrderServiceInterface
{
    public function findPage(PaginationParams $params, ?string $type = null, ?string $status = null, ?int $employeeId = null): PaginatedResult;
    public function findById(int $id): array;
    public function create(array $data, ?int $actorId = null): array;
    public function update(int $id, array $data, ?int $actorId = null): array;
    public function delete(int $id, ?int $actorId = null): void;
    public function sign(int $id, ?int $actorId = null): array;
    /** @return array{pdf: string, fileName: string} */
    public function pdf(int $id, ?int $templateId = null, ?int $actorId = null): array;
    public function findForEmployee(int $employeeId): array;
}
