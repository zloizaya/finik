<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class AbsenceTypeInUseException extends \RuntimeException
{
    private function __construct(
        int $typeId,
        private readonly int $usageCount,
    ) {
        parent::__construct("Absence type {$typeId} is used by {$usageCount} absences.");
    }

    public static function forType(int $typeId, int $usageCount): self
    {
        return new self($typeId, $usageCount);
    }

    public function getUsageCount(): int
    {
        return $this->usageCount;
    }
}
