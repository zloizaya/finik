<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\Service;

use App\Module\DocumentTemplate\Domain\ValueObject\OfficeTemplateInfo;

/**
 * Определение типа и проверка загруженного файла шаблона.
 */
interface TemplateInspectorInterface
{
    /**
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException
     */
    public function inspect(string $fileContents, string $fileName = 'template'): OfficeTemplateInfo;

    /** Расширение файла (без точки) для MIME-типа хранилища. */
    public function extensionFor(string $mimeType): string;
}
