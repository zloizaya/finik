<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\Exception;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use RuntimeException;

/**
 * Base exception for template resolution failures that must be returned as HTTP 422.
 */
abstract class DocumentTemplateResolutionException extends RuntimeException
{
    /**
     * @param list<DocumentTemplate> $availableTemplates
     */
    public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly string $documentType,
        private readonly array $availableTemplates,
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function documentType(): string
    {
        return $this->documentType;
    }

    /**
     * @return list<DocumentTemplate>
     */
    public function availableTemplates(): array
    {
        return $this->availableTemplates;
    }
}
