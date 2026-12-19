<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Exception;

use DomainException;

final class StaffPositionInUseException extends DomainException
{
    public function __construct(private readonly int $usageCount)
    {
        parent::__construct(sprintf('Staff position is used by %d unit(s).', $usageCount));
    }

    public function getUsageCount(): int
    {
        return $this->usageCount;
    }
}
