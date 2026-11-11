<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Enum;

enum AccountingEventType: string
{
    case InvoiceCreated = 'invoice.created';
    case InvoicePaymentRegistered = 'invoice.payment_registered';
    case DealWon = 'deal.won';
    case DealLost = 'deal.lost';
    case Manual = 'manual';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isManual(): bool
    {
        return $this === self::Manual;
    }
}
