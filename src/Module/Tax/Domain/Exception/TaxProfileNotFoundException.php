<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaxProfileNotFoundException extends \RuntimeException
{
    public static function forId(int $id): self { return new self("Tax profile {$id} not found."); }
}
