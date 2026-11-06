<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Enum;

enum TaxObligationStatus: string
{
    case Planned = 'planned';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
