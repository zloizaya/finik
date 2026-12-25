<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\EmployeeDocumentKind;

interface EmployeeDocumentKindRepositoryInterface
{
    public function findById(int $id): ?EmployeeDocumentKind;

    public function findByCode(string $code): ?EmployeeDocumentKind;

    /**
     * @return list<EmployeeDocumentKind>
     */
    public function findAll(bool $activeOnly = false): array;

    public function save(EmployeeDocumentKind $kind): void;
}
