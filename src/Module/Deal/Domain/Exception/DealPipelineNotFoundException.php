<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class DealPipelineNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Deal pipeline {$id} not found.");
    }
}
