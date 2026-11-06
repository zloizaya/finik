<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaxObligationValidationException extends \InvalidArgumentException
{
    public static function invalidTransaction(): self { return new self('Payment transaction must be an expense in RUB.'); }
    public static function invalidField(string $field): self { return new self("Invalid field: {$field}."); }
}
