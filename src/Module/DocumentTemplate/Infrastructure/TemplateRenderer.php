<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Infrastructure;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\Service\TemplateRendererInterface;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateRenderer;

/**
 * Маршрутизация рендера по MIME-типу шаблона: HTML или OOXML (DOCX/XLSX).
 */
final readonly class TemplateRenderer implements TemplateRendererInterface
{
    public function __construct(
        private OfficeTemplateRenderer $office,
        private HtmlTemplateRenderer $html,
    ) {
    }

    public function renderToHtml(string $fileContents, string $mimeType, array $values): string
    {
        if ($mimeType === HtmlTemplateRenderer::MIME_HTML) {
            return $this->html->renderToHtml($fileContents, $mimeType, $values);
        }

        if ($mimeType === OfficeTemplateRenderer::MIME_DOCX || $mimeType === OfficeTemplateRenderer::MIME_XLSX) {
            return $this->office->renderToHtml($fileContents, $mimeType, $values);
        }

        throw DocumentTemplateUnsupportedTypeException::forMimeType($mimeType);
    }

    public function renderToDocx(string $fileContents, string $mimeType, array $values): string
    {
        if ($mimeType === HtmlTemplateRenderer::MIME_HTML) {
            throw DocumentTemplateUnsupportedTypeException::forMimeType($mimeType);
        }

        return $this->office->renderToDocx($fileContents, $mimeType, $values);
    }
}
