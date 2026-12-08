<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Дубликат машинного кода типа отсутствия.
 *
 * Отдельное исключение (а не AbsenceTypeInUseException), потому что UI
 * показывает ошибку у поля `code`, а не предлагает архивирование.
 */
#[UserException]
final class AbsenceTypeConflictException extends \RuntimeException
{
    public static function duplicateCode(string $code): self
    {
        return new self("Absence type with code \"{$code}\" already exists.");
    }
}
