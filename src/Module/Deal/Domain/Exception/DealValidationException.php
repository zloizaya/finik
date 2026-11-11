<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

use function implode;

#[UserException]
final class DealValidationException extends \RuntimeException
{
    public static function invalid(string $message): self
    {
        return new self($message);
    }

    public static function stageNotInPipeline(int $stageId, int $pipelineId): self
    {
        return new self("Stage {$stageId} does not belong to pipeline {$pipelineId}.");
    }

    public static function inactiveType(int $typeId): self
    {
        return new self("Deal type {$typeId} is inactive.");
    }

    public static function unknownCurrency(string $currency): self
    {
        return new self("Currency {$currency} does not exist or is inactive.");
    }

    public static function negativeAmount(int $amount): self
    {
        return new self("Deal amount must not be negative, {$amount} given.");
    }

    public static function duplicateExternalId(string $externalId): self
    {
        return new self("Deal with external id {$externalId} already exists.");
    }

    public static function invalidColor(string $color): self
    {
        return new self("Color must match #RRGGBB, {$color} given.");
    }

    /**
     * @param list<string> $keys
     */
    public static function unknownDocumentPlaceholders(array $keys): self
    {
        return new self('Unknown document template placeholders: ' . implode(', ', $keys));
    }

    public static function documentTemplateMustBeDocx(int $templateId): self
    {
        return new self("Document template {$templateId} must be a DOCX file.");
    }

    public static function documentNotBelongsToDeal(int $documentId, int $dealId): self
    {
        return new self("Document {$documentId} does not belong to deal {$dealId}.");
    }
}
