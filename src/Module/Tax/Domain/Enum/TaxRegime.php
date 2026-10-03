<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Enum;

enum TaxRegime: string
{
    case USN_INCOME = 'usn_income';
    case USN_INCOME_EXPENSE = 'usn_income_expense';
    case PATENT = 'patent';
    case OSNO = 'osno';
}
