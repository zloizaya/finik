<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\ValueObject;

use App\Module\DocumentTemplate\Domain\Enum\DocumentType;

/**
 * Описание встроенного (поставляемого с приложением) шаблона.
 */
final readonly class BuiltinTemplateDefinition
{
    public function __construct(
        public DocumentType $documentType,
        public string $name,
        public string $fileName,
        public string $storagePath,
        public string $mimeType = 'text/html',
    ) {
    }
}
