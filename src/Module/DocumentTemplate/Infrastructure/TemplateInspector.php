<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Infrastructure;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\Service\TemplateInspectorInterface;
use App\Module\DocumentTemplate\Domain\ValueObject\OfficeTemplateInfo;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateInspector;

use function str_starts_with;
use function strlen;

/**
 * Определяет тип шаблона по содержимому и делегирует проверку нужному
 * инспектору: OOXML-архив (DOCX/XLSX) или HTML.
 */
final readonly class TemplateInspector implements TemplateInspectorInterface
{
    public function __construct(
        private OfficeTemplateInspector $office,
        private HtmlTemplateInspector $html,
    ) {
    }

    public function inspect(string $fileContents, string $fileName = 'template'): OfficeTemplateInfo
    {
        if (strlen($fileContents) === 0) {
            throw DocumentTemplateUnsupportedTypeException::forExtension(['docx', 'xlsx', 'html', 'htm']);
        }

        if (str_starts_with($fileContents, "PK\x03\x04")) {
            return $this->office->inspect($fileContents, $fileName);
        }

        if (HtmlTemplateInspector::isHtmlContent($fileContents)) {
            return $this->html->inspect($fileContents, $fileName);
        }

        throw DocumentTemplateUnsupportedTypeException::forExtension(['docx', 'xlsx', 'html', 'htm']);
    }

    public function extensionFor(string $mimeType): string
    {
        if ($mimeType === HtmlTemplateInspector::MIME_HTML) {
            return $this->html->extensionFor($mimeType);
        }

        return $this->office->extensionFor($mimeType);
    }
}
