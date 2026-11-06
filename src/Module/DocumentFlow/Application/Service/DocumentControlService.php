<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Application\Service;

use App\Module\DocumentFlow\Domain\Enum\DocumentStatus;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentAttachmentGuardInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentControlServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

final readonly class DocumentControlService implements DocumentControlServiceInterface
{
    public function __construct(
        private DocumentRepositoryInterface $documents,
        private DocumentAttachmentGuardInterface $attachments,
        private DocumentCompletenessChecker $completeness,
    ) {
    }

    public function incompleteReport(): array
    {
        $page = $this->documents->searchPage([], new PaginationParams(1, 200));
        $items = [];
        foreach ($page->getItems() as $document) {
            $check = $this->completeness->check($document);
            if (!$check['complete']) {
                $items[] = [
                    'id' => $document->getId(),
                    'number' => $document->getNumber(),
                    'kind' => $document->getKind()->value,
                    'missing' => $check['missing'],
                ];
            }
        }

        return ['items' => $items, 'total' => count($items)];
    }

    public function duplicatesReport(): array
    {
        $page = $this->documents->searchPage([], new PaginationParams(1, 200));
        $groups = [];
        foreach ($page->getItems() as $document) {
            $key = implode('|', [
                $document->getKind()->value,
                (string) $document->getAmount(),
                $document->getIssuedAt()->format('Y-m-d'),
                (string) $document->getCounterpartyId(),
            ]);
            $groups[$key][] = $document;
        }
        $result = [];
        foreach ($groups as $key => $documents) {
            if (count($documents) < 2) {
                continue;
            }
            $result[] = [
                'key' => $key,
                'documents' => array_map(static fn ($document): array => [
                    'id' => $document->getId(),
                    'number' => $document->getNumber(),
                    'kind' => $document->getKind()->value,
                    'amount' => $document->getAmount(),
                    'issuedAt' => $document->getIssuedAt()->format('Y-m-d'),
                    'counterpartyId' => $document->getCounterpartyId(),
                ], $documents),
            ];
        }

        return ['groups' => $result, 'total' => count($result)];
    }

    public function staleDraftsReport(int $days = 7): array
    {
        $threshold = new DateTimeImmutable('-' . max(1, $days) . ' days');
        $page = $this->documents->searchPage(
            ['status' => DocumentStatus::Draft->value],
            new PaginationParams(1, 200),
        );
        $items = [];
        foreach ($page->getItems() as $document) {
            $updated = $document->getUpdatedAt() ?? $document->getCreatedAt();
            if ($updated < $threshold) {
                $items[] = [
                    'id' => $document->getId(),
                    'number' => $document->getNumber(),
                    'kind' => $document->getKind()->value,
                    'updatedAt' => $updated->format('Y-m-d'),
                    'days' => (int) $updated->diff($threshold)->days,
                ];
            }
        }

        return ['items' => $items, 'total' => count($items)];
    }
}
