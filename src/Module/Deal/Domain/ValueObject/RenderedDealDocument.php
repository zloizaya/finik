<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\ValueObject;

/**
 * Готовый бинарный документ сделки (DOCX) для отдачи в HTTP-ответ.
 */
final readonly class RenderedDealDocument
{
    public function __construct(
        public string $contents,
        public string $mimeType,
        public string $fileName,
    ) {
    }
}
