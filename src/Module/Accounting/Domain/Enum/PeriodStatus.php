<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Enum;

enum PeriodStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
