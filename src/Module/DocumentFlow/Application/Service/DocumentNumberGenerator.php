<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Application\Service;

use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use DateTimeImmutable;

final readonly class DocumentNumberGenerator
{
    public function __construct(
        private DocumentRepositoryInterface $documents,
        private DocumentNumberingServiceInterface $numbering,
    ) {
    }

    public function generate(DocumentKind $kind, DateTimeImmutable $issuedAt): string
    {
        if ($kind !== DocumentKind::Invoice) {
            $type = $this->documentType($kind);
            if ($this->numbering->isEnabled($type->value)) {
                return $this->numbering->generate($type->value, $issuedAt);
            }
        }

        $prefix = $kind->prefix();
        $year = (int) $issuedAt->format('Y');
        $sequence = $this->documents->findMaxNumberSequence($kind->value, $prefix, $year) + 1;

        return sprintf('%s-%d-%04d', $prefix, $year, $sequence);
    }

    public function isCustomEnabled(DocumentKind $kind): bool
    {
        if ($kind === DocumentKind::Invoice) {
            return false;
        }

        return $this->numbering->isEnabled($this->documentType($kind)->value);
    }

    private function documentType(DocumentKind $kind): DocumentType
    {
        return match ($kind) {
            DocumentKind::Invoice => DocumentType::INVOICE,
            DocumentKind::Act => DocumentType::ACT,
            DocumentKind::Contract => DocumentType::CONTRACT,
            DocumentKind::Upd => DocumentType::UPD,
            DocumentKind::Torg12 => DocumentType::TORG12,
            DocumentKind::Ttn => DocumentType::TTN,
            DocumentKind::Other => DocumentType::OTHER,
        };
    }
}
