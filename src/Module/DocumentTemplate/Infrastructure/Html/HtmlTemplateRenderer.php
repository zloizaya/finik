<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Infrastructure\Html;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\Service\TemplateRendererInterface;
use App\Module\DocumentTemplate\Domain\ValueObject\TrustedHtml;

use function array_key_exists;
use function array_pop;
use function count;
use function htmlspecialchars;
use function is_array;
use function is_bool;
use function is_scalar;
use function preg_match_all;
use function sprintf;
use function strlen;
use function strtolower;
use function substr;
use function trim;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

/**
 * Рендер HTML-шаблонов печатных форм.
 *
 * Поддерживает плоские плейсхолдеры `{{key}}` (значения экранируются, кроме
 * `TrustedHtml`) и условные блоки `{{#key}}...{{/key}}` / `{{^key}}...{{/key}}`
 * с произвольной вложенностью. Режимные флаги `forPDF`/`forPRINT` передаются
 * как булевы значения.
 */
final readonly class HtmlTemplateRenderer implements TemplateRendererInterface
{
    public const MIME_HTML = 'text/html';

    /**
     * Токен плейсхолдера/условия. Группа 1 — модификатор (`#`, `^`, `/` или
     * пусто), группа 2 — ключ в формате проекта.
     */
    public const TOKEN_PATTERN = '/\{\{\s*([#^\/]?)\s*([A-Za-z0-9_.]+)\s*\}\}/';

    public function __construct(
        private HtmlTemplateSanitizer $sanitizer,
    ) {
    }

    /**
     * @param array<string, mixed> $values
     *
     * @throws DocumentTemplateUnsupportedTypeException
     * @throws DocumentTemplateRenderFailedException
     */
    public function renderToHtml(string $fileContents, string $mimeType, array $values): string
    {
        if ($mimeType !== self::MIME_HTML) {
            throw DocumentTemplateUnsupportedTypeException::forMimeType($mimeType);
        }

        // Повторная проверка на рендере: шаблон в хранилище мог быть подменён.
        try {
            $this->sanitizer->sanitize($fileContents);
        } catch (\Throwable $exception) {
            throw DocumentTemplateRenderFailedException::fromThrowable($exception);
        }

        return $this->render($fileContents, $values);
    }

    public function renderToDocx(string $fileContents, string $mimeType, array $values): string
    {
        throw DocumentTemplateUnsupportedTypeException::forMimeType($mimeType);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @throws DocumentTemplateRenderFailedException
     */
    private function render(string $html, array $values): string
    {
        if (preg_match_all(self::TOKEN_PATTERN, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === 0) {
            return $html;
        }

        /** @var list<array{key: string, active: bool, parentActive: bool}> $frames */
        $frames = [];
        /** @var list<string> $buffers */
        $buffers = [''];
        $active = true;
        $cursor = 0;
        $htmlLength = strlen($html);

        foreach ($matches as $match) {
            $token = $match[0][0];
            $offset = $match[0][1];
            $modifier = $match[1][0];
            $key = $match[2][0];

            if ($active && $offset > $cursor) {
                $buffers[count($buffers) - 1] .= substr($html, $cursor, $offset - $cursor);
            }
            $cursor = $offset + strlen($token);

            if ($modifier === '#' || $modifier === '^') {
                $parentActive = $active;
                $isTruthy = $this->isTruthy($values[$key] ?? null);
                $frameActive = $parentActive && ($modifier === '^' ? !$isTruthy : $isTruthy);
                $frames[] = ['key' => $key, 'active' => $frameActive, 'parentActive' => $parentActive];
                $buffers[] = '';
                $active = $frameActive;
                continue;
            }

            if ($modifier === '/') {
                $frame = array_pop($frames);

                if ($frame === null || $frame['key'] !== $key) {
                    throw DocumentTemplateRenderFailedException::malformedTemplate(
                        sprintf('unexpected closing conditional {{/%s}}.', $key),
                    );
                }

                $inner = array_pop($buffers);
                if ($frame['active']) {
                    $buffers[count($buffers) - 1] .= $inner;
                }
                $active = $frame['parentActive'];
                continue;
            }

            if ($active) {
                $buffers[count($buffers) - 1] .= $this->placeholder($key, $values);
            }
        }

        if ($frames !== []) {
            $open = $frames[count($frames) - 1];
            throw DocumentTemplateRenderFailedException::malformedTemplate(
                sprintf('unclosed conditional {{#%s}}.', $open['key']),
            );
        }

        if ($active && $cursor < $htmlLength) {
            $buffers[count($buffers) - 1] .= substr($html, $cursor);
        }

        return $buffers[0];
    }

    /**
     * @param array<string, mixed> $values
     */
    private function placeholder(string $key, array $values): string
    {
        if (!array_key_exists($key, $values)) {
            return '';
        }

        $value = $values[$key];

        if ($value instanceof TrustedHtml) {
            return $value->html;
        }

        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '';
        }

        if (is_array($value)) {
            return '';
        }

        if (!is_scalar($value)) {
            return '';
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function isTruthy(mixed $value): bool
    {
        if ($value instanceof TrustedHtml) {
            return trim($value->html) !== '';
        }

        if (is_bool($value)) {
            return $value;
        }

        if ($value === null || is_array($value) || !is_scalar($value)) {
            return false;
        }

        $string = trim((string) $value);

        return $string !== '' && $string !== '0' && strtolower($string) !== 'false';
    }
}
