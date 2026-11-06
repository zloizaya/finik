<?php

declare(strict_types=1);

namespace App\Module\Attachment\Application\Service;

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentAttachmentGuardInterface;

/**
 * Реализация guard'а вложений документа: зависимость Attachment -> Document,
 * обратной зависимости нет (DocumentService видит только интерфейс).
 */
final readonly class AttachmentDocumentGuard implements DocumentAttachmentGuardInterface
{
    public function __construct(private AttachmentRepositoryInterface $attachments)
    {
    }

    public function hasAttachments(int $documentId): bool
    {
        return $this->attachments->findByEntity(Attachment::ENTITY_TYPE_DOCUMENT, (string) $documentId) !== [];
    }
}
