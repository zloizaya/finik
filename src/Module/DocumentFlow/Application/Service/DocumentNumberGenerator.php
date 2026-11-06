<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Application\Service;

use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;

final readonly class DocumentNumberGenerator
{
    public function __construct(private DocumentRepositoryInterface $documents)
    {
    }

    public function generate(DocumentKind $kind, int $year): string
    {
        $prefix = $kind->prefix();
        $sequence = $this->documents->findMaxNumberSequence($kind->value, $prefix, $year) + 1;

        return sprintf('%s-%d-%04d', $prefix, $year, $sequence);
    }
}
