<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\Exception;

use App\Module\DocumentTemplate\Domain\Enum\DocumentType;

final class NoActiveTemplateException extends DocumentTemplateResolutionException
{
    public static function forType(string $documentType): self
    {
        $label = DocumentType::tryFrom($documentType)?->label() ?? $documentType;

        return new self(
            sprintf(
                'Для документа «%s» не выбран активный шаблон. Загрузите и активируйте шаблон в настройках.',
                $label,
            ),
            'document_template_missing',
            $documentType,
            [],
        );
    }
}
