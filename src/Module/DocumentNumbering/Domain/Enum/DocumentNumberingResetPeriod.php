<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Domain\Enum;

enum DocumentNumberingResetPeriod: string
{
    case NEVER = 'never';
    case YEARLY = 'yearly';
    case QUARTERLY = 'quarterly';
    case MONTHLY = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::NEVER => 'Никогда',
            self::YEARLY => 'Ежегодно',
            self::QUARTERLY => 'Ежеквартально',
            self::MONTHLY => 'Ежемесячно',
        };
    }

    public function periodKey(\DateTimeImmutable $date): string
    {
        return match ($this) {
            self::NEVER => 'all',
            self::YEARLY => $date->format('Y'),
            self::QUARTERLY => $date->format('Y') . '-Q' . (int) ceil((int) $date->format('n') / 3),
            self::MONTHLY => $date->format('Y-m'),
        };
    }
}
