<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Enum;

enum DocumentKind: string
{
    case Upd = 'upd';
    case Torg12 = 'torg12';
    case Ttn = 'ttn';
    case Act = 'act';
    case Invoice = 'invoice';
    case Contract = 'contract';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Upd => 'УПД',
            self::Torg12 => 'ТОРГ-12',
            self::Ttn => 'ТТН',
            self::Act => 'Акт',
            self::Invoice => 'Счёт',
            self::Contract => 'Договор',
            self::Other => 'Другой',
        };
    }

    public function prefix(): string
    {
        return match ($this) {
            self::Upd => 'UPD',
            self::Torg12 => 'TORG12',
            self::Ttn => 'TTN',
            self::Act => 'ACT',
            self::Invoice => 'INV',
            self::Contract => 'CONTRACT',
            self::Other => 'DOC',
        };
    }
}
