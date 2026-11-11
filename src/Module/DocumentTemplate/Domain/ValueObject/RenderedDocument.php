<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\ValueObject;

/**
 * Готовый бинарный документ, отрендеренный из пользовательского шаблона.
 *
 * Бинарь нигде не сохраняется: DOCX собирается по требованию, а хранилище
 * шаблонов остаётся неизменным.
 */
final readonly class RenderedDocument
{
    public function __construct(
        public string $contents,
        public string $mimeType,
        public string $fileName,
    ) {
    }
}
