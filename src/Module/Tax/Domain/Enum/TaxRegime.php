<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Enum;

enum TaxRegime: string
{
    case USN_INCOME = 'usn_income';
    case USN_INCOME_EXPENSE = 'usn_income_expense';
    case PATENT = 'patent';
    case OSNO = 'osno';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::USN_INCOME => 'УСН «Доходы»',
            self::USN_INCOME_EXPENSE => 'УСН «Доходы минус расходы»',
            self::PATENT => 'Патент',
            self::OSNO => 'ОСНО',
        };
    }
}
