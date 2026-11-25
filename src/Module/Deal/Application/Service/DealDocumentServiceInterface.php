<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Deal\Domain\ValueObject\RenderedDealDocument;
use App\Module\DocumentFlow\Domain\Entity\Document;

interface DealDocumentServiceInterface
{
    /**
     * Создаёт документ из шаблона и привязывает его к сделке.
     *
     * @param string $documentType значение DocumentKind (upd|torg12|ttn|act|invoice|contract|other)
     */
    public function generate(
        int $dealId,
        string $documentType,
        int $templateId,
        ?int $actorId = null,
    ): Document;

    /**
     * DOCX-рендер документа, принадлежащего сделке; бинарь не хранится.
     *
     * @throws \App\Module\Deal\Domain\Exception\DealNotFoundException
     * @throws \App\Module\Deal\Domain\Exception\DealValidationException
     */
    public function downloadDocx(int $dealId, int $documentId): RenderedDealDocument;
}
