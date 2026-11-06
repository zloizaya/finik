<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Service;

interface DocumentAttachmentGuardInterface
{
    public function hasAttachments(int $documentId): bool;
}
