<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Service;

use App\Module\DocumentFlow\Domain\Entity\Document;

interface DocumentServiceInterface
{
    /** @param array<string, mixed> $data */
    public function create(array $data, ?int $actorId = null): Document;

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data, ?int $actorId = null): Document;

    public function archive(int $id, string $reason, ?int $actorId = null): Document;
    public function unarchive(int $id, ?int $actorId = null): Document;
    public function restore(int $id, ?int $actorId = null): Document;
    public function delete(int $id, ?int $actorId = null): void;

    /**
     * Документы, созданные из сущности (`deal`, `invoice`, `transaction`),
     * в порядке `id ASC`.
     *
     * @return list<Document>
     */
    public function findBySource(string $sourceEntityType, int $sourceEntityId): array;

    /** @return array{complete: bool, missing: list<string>} */
    public function checkCompleteness(int $id): array;

    /** @param list<int> $ids */
    public function bulkCheckCompleteness(array $ids): array;

    public function generateFromSource(
        string $kind,
        string $sourceEntityType,
        int $sourceEntityId,
        ?int $actorId = null,
    ): Document;
}
