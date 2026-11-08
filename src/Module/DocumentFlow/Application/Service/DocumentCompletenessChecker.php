<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Application\Service;

use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Repository\DocumentRequirementRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentAttachmentGuardInterface;

final readonly class DocumentCompletenessChecker
{
    public function __construct(
        private DocumentRequirementRepositoryInterface $requirements,
        private DocumentAttachmentGuardInterface $attachments,
    ) {
    }

    /** @return array{complete: bool, missing: list<string>} */
    public function check(Document $document): array
    {
        $missing = [];
        foreach ($this->requirements->findByKind($document->getKind()->value) as $requirement) {
            if (!$requirement->isRequired()) {
                continue;
            }
            $documentId = $document->getId();
            $present = match ($requirement->getField()) {
                'number' => trim($document->getNumber()) !== '',
                'issued_at' => true,
                'amount' => $document->getAmount() !== null,
                'currency' => $document->getCurrency() !== '',
                'counterparty_id' => $document->getCounterpartyId() !== null,
                'signatures' => $document->getSignatures() !== null && $document->getSignatures() !== [],
                'attachments' => $documentId !== null && $this->attachments->hasAttachments($documentId),
                default => true,
            };
            if (!$present) {
                $missing[] = $requirement->getField();
            }
        }

        return ['complete' => $missing === [], 'missing' => $missing];
    }
}
