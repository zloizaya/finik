<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\Service;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateNotSelectableException;
use App\Module\DocumentTemplate\Domain\Exception\MultipleTemplatesException;
use App\Module\DocumentTemplate\Domain\Exception\NoActiveTemplateException;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;

/**
 * Resolves the template that must be used for PDF generation.
 *
 * The system keeps a single-active-template-per-document-type invariant.
 * When it is violated, the caller receives a structured 422 error and must
 * pass an explicit `templateId` to choose the template.
 */
final readonly class DocumentTemplateResolver
{
    public function __construct(
        private DocumentTemplateRepositoryInterface $templates,
    ) {
    }

    /**
     * @throws NoActiveTemplateException
     * @throws MultipleTemplatesException
     * @throws DocumentTemplateNotSelectableException
     */
    public function resolve(string $documentType, ?int $templateId = null): DocumentTemplate
    {
        $templates = $this->templates->findByType($documentType);
        $activeTemplates = array_values(array_filter(
            $templates,
            static fn (DocumentTemplate $template): bool => $template->isActive(),
        ));

        if ($templateId !== null) {
            $template = $this->templates->findById($templateId);

            if (
                $template === null
                || $template->getDocumentType()->value !== $documentType
                || !$template->isActive()
            ) {
                throw DocumentTemplateNotSelectableException::forId($templateId, $documentType, $activeTemplates);
            }

            return $template;
        }

        if ($activeTemplates === []) {
            throw NoActiveTemplateException::forType($documentType);
        }

        if (count($activeTemplates) > 1) {
            throw MultipleTemplatesException::forType($documentType, $activeTemplates);
        }

        return $activeTemplates[0];
    }
}
