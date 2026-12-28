<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class TaxProfileValidationException extends \InvalidArgumentException
{
    public static function invalidField(string $message): self { return new self($message); }
}
