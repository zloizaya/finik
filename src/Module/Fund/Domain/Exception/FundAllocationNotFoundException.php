<?php

declare(strict_types=1);

namespace App\Module\Fund\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class FundAllocationNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self
    {
        return new self("Fund allocation {$id} not found.");
    }
}
