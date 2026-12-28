<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Domain\Exception;

final class WazzupNotConfiguredException extends WazzupException
{
    public static function apiKey(): self
    {
        return new self('API-ключ Wazzup не настроен.');
    }
}
