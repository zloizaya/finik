<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Infrastructure\Html;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use DOMDocument;
use DOMElement;
use DOMNode;

use function html_entity_decode;
use function in_array;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function mb_check_encoding;
use function preg_match;
use function preg_match_all;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function trim;

/**
 * Проверка безопасности пользовательского HTML-шаблона.
 *
 * Шаблон принимается только целиком: при обнаружении опасной разметки
 * загрузка отклоняется (исключение), а не «подчищается» молча — пользователь
 * должен увидеть, что именно запрещено. Разрешены таблицы, базовое
 * форматирование, инлайн-CSS без внешних ресурсов и raster-картинки в data URI.
 * Скрипты, iframe/object/embed, обработчики событий, javascript:-URL и любые
 * внешние http(s)-ссылки/ресурсы запрещены.
 */
final readonly class HtmlTemplateSanitizer
{
    /** Теги, которые безопасны для печатного HTML-бланка и поддерживаются mPDF. */
    private const ALLOWED_TAGS = [
        'html', 'head', 'body', 'title', 'meta',
        'style',
        'div', 'span', 'p', 'br', 'hr', 'pre', 'code', 'blockquote',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'small', 'sub', 'sup',
        'ul', 'ol', 'li', 'dl', 'dt', 'dd',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col',
        'section', 'article', 'header', 'footer', 'main', 'aside', 'nav',
        'figure', 'figcaption',
        'img', 'a', 'font',
    ];

    /** Атрибуты-ссылки и ресурсы, для которых проверяется URL. */
    private const URL_ATTRIBUTES = ['src', 'href', 'background', 'poster', 'action', 'formaction', 'cite', 'data'];

    /** Атрибуты, запрещённые целиком (встраивание документов/наборов правил). */
    private const FORBIDDEN_ATTRIBUTES = [
        'srcdoc', 'srcset', 'xlink:href', 'http-equiv', 'manifest', 'ping', 'nonce',
    ];

    private const DATA_IMAGE_PATTERN = '#^data:image/(?:png|jpe?g|gif|webp|bmp);base64,[A-Za-z0-9+/=\s]+$#i';

    private const PLACEHOLDER_ONLY_PATTERN = '/^\{\{\s*[A-Za-z0-9_.]+\s*\}\}$/';

    /**
     * @throws DocumentTemplateInvalidDocumentException
     */
    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            throw DocumentTemplateInvalidDocumentException::malformedHtml('empty');
        }

        if (!mb_check_encoding($html, 'UTF-8')) {
            throw DocumentTemplateInvalidDocumentException::malformedHtml('non-utf8');
        }

        // PHP/XML-инструкции в шаблоне не нужны и могут быть исполнены сервером.
        if (preg_match('/<\?(?:php|=|xml)/i', $html) === 1) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml('PHP/XML processing instructions are not allowed.');
        }

        // Быстрая проверка сырого текста ловит опасные теги даже в кривой разметке.
        if (
            preg_match(
                '/<\s*(?:script|iframe|object|embed|applet|frame|frameset|form|input|button|textarea|select|svg|math|link|base|video|audio|source)\b/i',
                $html,
            ) === 1
        ) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml('forbidden tag found.');
        }

        if (preg_match('/<\s*meta\b(?![^>]*\bcharset\s*=)[^>]*>/i', $html) === 1) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml('only meta charset is allowed.');
        }

        if (preg_match('/(?:javascript|vbscript)\s*:/i', $html) === 1) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml('javascript: URLs are not allowed.');
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $document = new DOMDocument('1.0', 'UTF-8');
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            throw DocumentTemplateInvalidDocumentException::malformedHtml('parse error');
        }

        $this->validateChildren($document);

        return $html;
    }

    /**
     * @throws DocumentTemplateInvalidDocumentException
     */
    private function validateChildren(DOMNode $node): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $this->validateElement($child);
                $this->validateChildren($child);
            }
        }
    }

    /**
     * @throws DocumentTemplateInvalidDocumentException
     */
    private function validateElement(DOMElement $element): void
    {
        $tag = strtolower($element->tagName);

        if (!in_array($tag, self::ALLOWED_TAGS, true)) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('tag <%s> is not allowed.', $tag));
        }

        if ($tag === 'style') {
            $this->assertSafeCss($element->textContent, 'style tag');
        }

        foreach ($element->attributes as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = (string) $attribute->nodeValue;

            if (str_starts_with($name, 'on')) {
                throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('event handler %s is not allowed.', $name));
            }

            if (in_array($name, self::FORBIDDEN_ATTRIBUTES, true)) {
                throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('attribute %s is not allowed.', $name));
            }

            if ($tag === 'meta' && $name !== 'charset') {
                throw DocumentTemplateInvalidDocumentException::unsafeHtml('only meta charset is allowed.');
            }

            if ($name === 'style') {
                $this->assertSafeCss($value, 'style attribute');
                continue;
            }

            if (in_array($name, self::URL_ATTRIBUTES, true)) {
                $this->assertSafeUrl($value, $tag, $name);
            }

            if (preg_match('/(?:javascript|vbscript)\s*:/i', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) === 1) {
                throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('unsafe URL in %s.', $name));
            }
        }
    }

    /**
     * @throws DocumentTemplateInvalidDocumentException
     */
    private function assertSafeUrl(string $value, string $tag, string $attribute): void
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            return;
        }

        // Плейсхолдер в src/href подставляется на рендере и экранируется;
        // сам по себе он безопасен и нужен пользовательским шаблонам.
        if (preg_match(self::PLACEHOLDER_ONLY_PATTERN, $trimmed) === 1) {
            return;
        }

        $lower = strtolower($trimmed);

        if (str_starts_with($lower, '#')) {
            return;
        }

        if ($tag === 'img' && $attribute === 'src' && preg_match(self::DATA_IMAGE_PATTERN, $trimmed) === 1) {
            return;
        }

        throw DocumentTemplateInvalidDocumentException::unsafeHtml(
            sprintf('external or unsupported URL in <%s %s="..."> is not allowed.', $tag, $attribute),
        );
    }

    /**
     * @throws DocumentTemplateInvalidDocumentException
     */
    private function assertSafeCss(string $css, string $where): void
    {
        $decoded = html_entity_decode($css, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lower = strtolower($decoded);

        if (str_contains($lower, '@import')) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('CSS @import is not allowed (%s).', $where));
        }

        if (preg_match('/expression\s*\(/i', $decoded) === 1) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('CSS expression() is not allowed (%s).', $where));
        }

        if (preg_match('/(?:javascript|vbscript)\s*:/i', $decoded) === 1) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('javascript: URL in CSS is not allowed (%s).', $where));
        }

        if (preg_match('/(?:behavior|-moz-binding)\s*:/i', $decoded) === 1) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('unsafe CSS property in %s.', $where));
        }

        if (preg_match('#https?://#i', $decoded) === 1) {
            throw DocumentTemplateInvalidDocumentException::unsafeHtml(sprintf('external http(s) URL in CSS is not allowed (%s).', $where));
        }

        if (preg_match_all('/url\s*\(\s*([\'"]?)(.*?)\1\s*\)/i', $decoded, $matches) > 0) {
            foreach ($matches[2] as $url) {
                if (preg_match(self::DATA_IMAGE_PATTERN, trim($url)) !== 1) {
                    throw DocumentTemplateInvalidDocumentException::unsafeHtml(
                        sprintf('CSS url() must use a raster data:image URI (%s).', $where),
                    );
                }
            }
        }
    }
}
