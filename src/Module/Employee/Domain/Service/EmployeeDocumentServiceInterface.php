<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Service;

use App\Module\Employee\Domain\Entity\EmployeeDocument;

interface EmployeeDocumentServiceInterface
{
    /**
     * @return list<array<string, mixed>>
     */
    public function findKinds(bool $activeOnly = false): array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createKind(array $data, ?int $actorId): array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateKind(int $id, array $data, ?int $actorId): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function findDocuments(int $employeeId, bool $activeOnly = false): array;

    /**
     * @return array<string, mixed>
     */
    public function findDocument(int $employeeId, int $documentId): array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createDocument(int $employeeId, array $data, ?int $actorId): array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateDocument(int $employeeId, int $documentId, array $data, ?int $actorId): array;

    public function deleteDocument(int $employeeId, int $documentId, ?int $actorId): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function findExpiring(int $days): array;
}
