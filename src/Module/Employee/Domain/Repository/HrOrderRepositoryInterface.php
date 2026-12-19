<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\HrOrder;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface HrOrderRepositoryInterface
{
    public function findById(int $id): ?HrOrder;
    public function findPage(PaginationParams $params, ?string $type = null, ?string $status = null, ?int $employeeId = null): PaginatedResult;
    public function findByEmployee(int $employeeId): array;
    public function save(HrOrder $order): void;
    public function delete(HrOrder $order): void;
}
