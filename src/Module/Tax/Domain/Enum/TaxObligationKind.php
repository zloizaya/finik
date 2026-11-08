<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Enum;

enum TaxObligationKind: string
{
    case UsnAdvance = 'usn_advance';
    case UsnYear = 'usn_year';
    case Patent = 'patent';
    case OsnoVat = 'osno_vat';
    case OsnoProfit = 'osno_profit';
    case Ndfl = 'ndfl';
    case Insurance = 'insurance';
    case Other = 'other';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
