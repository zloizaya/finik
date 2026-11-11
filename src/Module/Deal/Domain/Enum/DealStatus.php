<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Enum;

enum DealStatus: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isClosed(): bool
    {
        return $this === self::Won || $this === self::Lost;
    }
}
