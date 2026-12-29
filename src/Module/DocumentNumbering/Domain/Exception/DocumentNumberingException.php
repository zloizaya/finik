<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Domain\Exception;

use RuntimeException;

final class DocumentNumberingException extends RuntimeException
{
    public function __construct(string $message, private readonly int $httpStatus = 422)
    {
        parent::__construct($message);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public static function unknownType(string $type): self
    {
        return new self('Неизвестный тип документа: ' . $type, 404);
    }

    public static function invalid(string $message): self
    {
        return new self($message, 422);
    }

    public static function notEnabled(string $type): self
    {
        return new self('Автонумерация для типа «' . $type . '» не включена.', 409);
    }
}
