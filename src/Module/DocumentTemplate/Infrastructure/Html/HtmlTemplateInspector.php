<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Infrastructure\Html;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\Service\TemplateInspectorInterface;
use App\Module\DocumentTemplate\Domain\ValueObject\OfficeTemplateInfo;

use function array_keys;
use function array_pop;
use function count;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function sprintf;
use function str_starts_with;

/**
 * Проверка и разбор HTML-шаблона печатной формы.
 *
 * MIME определяется по содержимому: HTML-кандидат начинается с разметки
 * (после BOM/пробелов) и проходит санитайзер. Плейсхолдеры ищутся как в
 * плоских `{{key}}`, так и в условных `{{#key}}`/`{{^key}}`/`{{/key}}`.
 */
final readonly class HtmlTemplateInspector implements TemplateInspectorInterface
{
    public const MIME_HTML = HtmlTemplateRenderer::MIME_HTML;

    public function __construct(
        private HtmlTemplateSanitizer $sanitizer,
    ) {
    }

    public function inspect(string $fileContents, string $fileName = 'template'): OfficeTemplateInfo
    {
        if (!self::isHtmlContent($fileContents)) {
            throw DocumentTemplateUnsupportedTypeException::forExtension(['docx', 'xlsx', 'html', 'htm']);
        }

        $this->sanitizer->sanitize($fileContents);
        $this->assertBalancedConditionals($fileContents);

        return new OfficeTemplateInfo(
            self::MIME_HTML,
            self::extractKeys($fileContents),
            1,
        );
    }

    public static function isHtmlContent(string $contents): bool
    {
        $trimmed = ltrim($contents, "\xEF\xBB\xBF \t\r\n");

        if ($trimmed === '' || !str_starts_with($trimmed, '<')) {
            return false;
        }

        if (str_starts_with($trimmed, '<!--')) {
            return true;
        }

        return preg_match('/^<(?:!doctype\b|[a-z][a-z0-9:-]*)(?:\s|>|\/)/i', $trimmed) === 1;
    }

    /**
     * @return list<string>
     */
    public static function extractKeys(string $html): array
    {
        if (preg_match_all(HtmlTemplateRenderer::TOKEN_PATTERN, $html, $matches) === 0) {
            return [];
        }

        $keys = [];
        foreach ($matches[2] as $key) {
            $keys[$key] = true;
        }

        return array_keys($keys);
    }

    /**
     * @throws DocumentTemplateInvalidDocumentException
     */
    private function assertBalancedConditionals(string $html): void
    {
        if (preg_match_all(HtmlTemplateRenderer::TOKEN_PATTERN, $html, $matches, PREG_SET_ORDER) === 0) {
            return;
        }

        /** @var list<string> $stack */
        $stack = [];

        foreach ($matches as $match) {
            $modifier = $match[1];
            $key = $match[2];

            if ($modifier === '#' || $modifier === '^') {
                $stack[] = $key;
                continue;
            }

            if ($modifier === '/') {
                $open = array_pop($stack);
                if ($open !== $key) {
                    throw DocumentTemplateInvalidDocumentException::unsafeHtml(
                        sprintf('mismatched conditional block {{/%s}}.', $key),
                    );
                }
            }
        }

        if ($stack !== []) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml(
                sprintf('unclosed conditional block {{#%s}}.', $stack[count($stack) - 1]),
            );
        }
    }

    public function extensionFor(string $mimeType): string
    {
        if ($mimeType !== self::MIME_HTML) {
            throw DocumentTemplateUnsupportedTypeException::forMimeType($mimeType);
        }

        return 'html';
    }
}
