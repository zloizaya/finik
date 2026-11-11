<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DealConflictException extends \RuntimeException
{
    public static function cannotDeleteLastPipeline(): self
    {
        return new self('Cannot delete the last deal pipeline.');
    }

    public static function cannotDeleteLastStage(int $pipelineId): self
    {
        return new self("Cannot delete the last stage of pipeline {$pipelineId}.");
    }

    public static function pipelineInUse(int $pipelineId): self
    {
        return new self("Deal pipeline {$pipelineId} is used by deals or stages.");
    }

    public static function stageInUse(int $stageId): self
    {
        return new self("Deal stage {$stageId} is used by deals.");
    }

    public static function typeInUse(int $typeId): self
    {
        return new self("Deal type {$typeId} is used by deals.");
    }

    public static function tagInUse(int $tagId): self
    {
        return new self("Deal tag {$tagId} is used by deals.");
    }

    public static function invalidAutomationStage(int $stageId, string $expectedGroup): self
    {
        return new self("Stage {$stageId} must belong to the pipeline and have group {$expectedGroup}.");
    }

    public static function duplicatePipelineName(string $name): self
    {
        return new self("Deal pipeline with name \"{$name}\" already exists.");
    }

    public static function duplicateStageName(int $pipelineId, string $name): self
    {
        return new self("Deal stage with name \"{$name}\" already exists in pipeline {$pipelineId}.");
    }

    public static function duplicateTypeName(string $name): self
    {
        return new self("Deal type with name \"{$name}\" already exists.");
    }

    public static function duplicateTagName(string $name): self
    {
        return new self("Deal tag with name \"{$name}\" already exists.");
    }

    public static function defaultPipelineRequired(): self
    {
        return new self('A default deal pipeline is required.');
    }
}
