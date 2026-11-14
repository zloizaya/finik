<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\Exception;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;

final class DocumentTemplateNotSelectableException extends DocumentTemplateResolutionException
{
    /**
     * @param list<DocumentTemplate> $availableTemplates
     */
    public static function forId(int $templateId, string $documentType, array $availableTemplates): self
    {
        $label = DocumentType::tryFrom($documentType)?->label() ?? $documentType;

        return new self(
            sprintf(
                'Шаблон #%d недоступен для документа «%s»: он не найден, неактивен или относится к другому типу.',
                $templateId,
                $label,
            ),
            'document_template_not_selectable',
            $documentType,
            $availableTemplates,
        );
    }
}
