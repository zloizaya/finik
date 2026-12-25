<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\EmployeeDocument;
use DateTimeImmutable;

interface EmployeeDocumentRepositoryInterface
{
    public function findById(int $id): ?EmployeeDocument;

    public function findForEmployee(int $employeeId, int $documentId): ?EmployeeDocument;

    /**
     * @return list<EmployeeDocument>
     */
    public function findByEmployee(int $employeeId, bool $activeOnly = false): array;

    public function findDuplicate(int $employeeId, int $kindId, string $number, ?int $exceptId = null): ?EmployeeDocument;

    /**
     * Активные документы с истёкшим или истекающим сроком до указанной даты.
     *
     * @return list<EmployeeDocument>
     */
    public function findExpiring(DateTimeImmutable $until): array;

    /**
     * Активные документы со сроком действия в диапазоне дат включительно.
     *
     * @return list<EmployeeDocument>
     */
    public function findExpiringBetween(DateTimeImmutable $from, DateTimeImmutable $to): array;

    public function save(EmployeeDocument $document): void;

    public function delete(EmployeeDocument $document): void;
}
