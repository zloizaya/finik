<?php

declare(strict_types=1);

namespace App\Module\Tax\Domain\Enum;

enum TaxPeriodicity: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';
}
