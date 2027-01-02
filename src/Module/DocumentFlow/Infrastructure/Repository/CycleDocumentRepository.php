<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Infrastructure\Repository;

use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

final class CycleDocumentRepository extends AbstractCycleRepository implements DocumentRepositoryInterface
{
    protected function entityClass(): string
    {
        return Document::class;
    }

    public function findById(int $id): ?Document
    {
        /** @var Document|null $document */
        $document = $this->repository()->select()->where('id', $id)->where('deletedAt', null)->fetchOne();

        return $document;
    }

    public function findWithDeleted(int $id): ?Document
    {
        /** @var Document|null $document */
        $document = $this->repository()->select()->where('id', $id)->fetchOne();

        return $document;
    }

    public function existsNumber(string $kind, string $number, ?int $counterpartyId, ?int $exceptId = null): bool
    {
        $query = $this->repository()->select()->where('kind', $kind)->where('number', $number);
        if ($counterpartyId === null) {
            $query = $query->where('counterpartyId', null);
        } else {
            $query = $query->where('counterpartyId', $counterpartyId);
        }
        if ($exceptId !== null) {
            $query = $query->where('id', '!=', $exceptId);
        }

        return $query->count() > 0;
    }

    public function findMaxNumberSequence(string $kind, string $prefix, int $year): int
    {
        $like = $prefix . '-' . $year . '-%';
        /** @var list<Document> $documents */
        $documents = iterator_to_array(
            $this->repository()->select()->where('kind', $kind)->where('number', 'like', $like)->fetchAll(),
            false,
        );

        $max = 0;
        foreach ($documents as $document) {
            if (preg_match('/-(\d+)$/', $document->getNumber(), $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $max;
    }

    public function findBySource(string $sourceEntityType, int $sourceEntityId): array
    {
        /** @var list<Document> $documents */
        $documents = iterator_to_array(
            $this->repository()->select()
                ->where('sourceEntityType', $sourceEntityType)
                ->where('sourceEntityId', $sourceEntityId)
                ->where('deletedAt', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $documents;
    }

    public function findByInvoiceId(int $invoiceId): array
    {
        /** @var list<Document> $byInvoiceId */
        $byInvoiceId = iterator_to_array(
            $this->repository()->select()
                ->where('invoiceId', $invoiceId)
                ->where('deletedAt', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );
        $bySource = $this->findBySource('invoice', $invoiceId);

        /** @var array<int, Document> $documents */
        $documents = [];
        foreach ([...$byInvoiceId, ...$bySource] as $document) {
            $documentId = $document->getId();
            if ($documentId !== null) {
                $documents[$documentId] = $document;
            }
        }
        ksort($documents);

        return array_values($documents);
    }

    public function searchPage(array $filters, PaginationParams $params): PaginatedResult
    {
        /** @var Select<Document> $query */
        $query = $this->repository()->select();

        if (($filters['includeDeleted'] ?? false) !== true) {
            $query = $query->where('deletedAt', null);
        }
        foreach (['kind', 'status', 'counterpartyId', 'contractId', 'invoiceId', 'projectId', 'legalEntityId'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query = $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['archived'])) {
            $query = (bool) $filters['archived']
                ? $query->where('archivedAt', '!=', null)
                : $query->where('archivedAt', null);
        }
        if (isset($filters['from'])) {
            $query = $query->where('issuedAt', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query = $query->where('issuedAt', '<=', $filters['to']);
        }
        $term = $filters['q'] ?? null;
        if (is_string($term) && $term !== '') {
            $q = '%' . $term . '%';
            $ids = [];
            foreach (is_array($filters['counterpartyIds'] ?? null) ? $filters['counterpartyIds'] : [] as $counterpartyId) {
                if (is_int($counterpartyId)) {
                    $ids[] = $counterpartyId;
                }
            }
            $query = $query->where(static function (Select\QueryBuilder $select) use ($q, $ids): void {
                $select->where('number', 'like', $q)->orWhere('title', 'like', $q);
                if ($ids !== []) {
                    $select->orWhere('counterpartyId', 'in', $ids);
                }
            });
        }

        $query = $query->orderBy('id', 'ASC');

        return $this->paginate($query, ['id' => 'ASC'], $params);
    }

    public function save(Document $document): void
    {
        $this->persist($document);
    }

    public function delete(Document $document): void
    {
        $document->markDeleted();
        $this->persist($document);
    }
}
