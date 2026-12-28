<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Domain\Exception;

use Throwable;

final class WazzupApiException extends WazzupException
{
    private function __construct(string $message, private readonly ?string $errorCode = null)
    {
        parent::__construct($message);
    }

    public static function forStatus(int $status, string $body, ?string $errorCode = null): self
    {
        $message = $body !== '' ? $body : 'Wazzup API вернул HTTP ' . $status;

        return new self($message, $errorCode);
    }

    public static function transport(string $message): self
    {
        return new self('Wazzup API недоступен: ' . $message);
    }

    public static function malformedResponse(): self
    {
        return new self('Wazzup API вернул некорректный ответ.');
    }

    public static function fromThrowable(Throwable $exception): self
    {
        return new self($exception->getMessage());
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }
}
