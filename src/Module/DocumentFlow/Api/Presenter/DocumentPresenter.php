<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentFlow\Domain\Entity\Document;

/**
 * @implements PresenterInterface<Document>
 */
final readonly class DocumentPresenter implements PresenterInterface
{
    public function __construct(private CounterpartyRepositoryInterface $counterparties)
    {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Document) {
            return [];
        }
        $item = $value;
        $counterpartyId = $item->getCounterpartyId();

        return [
            'id' => $item->getId(),
            'number' => $item->getNumber(),
            'kind' => $item->getKind()->value,
            'kindLabel' => $item->getKind()->label(),
            'status' => $item->getStatus()->value,
            'statusLabel' => $item->getStatus()->label(),
            'issuedAt' => $item->getIssuedAt()->format('Y-m-d'),
            'counterpartyId' => $counterpartyId,
            'counterpartyName' => $counterpartyId === null
                ? null
                : $this->counterparties->findById($counterpartyId)?->getName(),
            'contractId' => $item->getContractId(),
            'invoiceId' => $item->getInvoiceId(),
            'projectId' => $item->getProjectId(),
            'legalEntityId' => $item->getLegalEntityId(),
            'legalEntityRequisiteId' => $item->getLegalEntityRequisiteId(),
            'counterpartyRequisiteId' => $item->getCounterpartyRequisiteId(),
            'amount' => $item->getAmount(),
            'currency' => $item->getCurrency(),
            'title' => $item->getTitle(),
            'description' => $item->getDescription(),
            'extra' => $item->getExtra(),
            'signatures' => $item->getSignatures(),
            'sourceEntityType' => $item->getSourceEntityType(),
            'sourceEntityId' => $item->getSourceEntityId(),
            'createdBy' => $item->getCreatedBy(),
            'createdAt' => $item->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $item->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $item->getDeletedAt()?->format(DATE_ATOM),
            'archivedAt' => $item->getArchivedAt()?->format(DATE_ATOM),
            'archiveReason' => $item->getArchiveReason(),
        ];
    }
}
