<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaxObligationConflictException extends \RuntimeException
{
    public static function alreadyPaid(int $id): self { return new self("Tax obligation {$id} is already paid."); }
    public static function paidCannotBeCancelled(int $id): self { return new self("Paid tax obligation {$id} cannot be cancelled."); }
    public static function notPlanned(int $id): self { return new self("Only planned tax obligation {$id} can be changed."); }
    public static function alreadyExists(): self { return new self('Tax obligation for this period already exists.'); }
}
