<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaxObligationNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self { return new self("Tax obligation {$id} not found."); }
}
