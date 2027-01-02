<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Repository;

use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface DocumentRepositoryInterface
{
    public function findById(int $id): ?Document;
    public function findWithDeleted(int $id): ?Document;
    public function existsNumber(string $kind, string $number, ?int $counterpartyId, ?int $exceptId = null): bool;
    public function findMaxNumberSequence(string $kind, string $prefix, int $year): int;
    /** @return list<Document> */
    public function findBySource(string $sourceEntityType, int $sourceEntityId): array;

    /**
     * Документы, связанные со счётом: по `invoice_id` или источнику `invoice`.
     * Удалённые не включаются, порядок — `id ASC`.
     *
     * @return list<Document>
     */
    public function findByInvoiceId(int $invoiceId): array;
    /** @param array<string, mixed> $filters
     *  @return PaginatedResult<Document>
     */
    public function searchPage(array $filters, PaginationParams $params): PaginatedResult;
    public function save(Document $document): void;
    public function delete(Document $document): void;
}
