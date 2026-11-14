<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\Exception;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;

final class MultipleTemplatesException extends DocumentTemplateResolutionException
{
    /**
     * @param list<DocumentTemplate> $availableTemplates
     */
    public static function forType(string $documentType, array $availableTemplates): self
    {
        $label = DocumentType::tryFrom($documentType)?->label() ?? $documentType;

        return new self(
            sprintf(
                'Для документа «%s» активно несколько шаблонов. Выберите шаблон для печати.',
                $label,
            ),
            'document_template_ambiguous',
            $documentType,
            $availableTemplates,
        );
    }
}
