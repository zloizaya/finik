<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Enum;

enum HrOrderType: string
{
    case HIRE = 'hire';
    case TRANSFER = 'transfer';
    case PROMOTION = 'promotion';
    case TERMINATION = 'termination';
    case VACATION = 'vacation';

    public function label(): string
    {
        return match ($this) {
            self::HIRE => 'Приём на работу',
            self::TRANSFER => 'Перевод',
            self::PROMOTION => 'Повышение',
            self::TERMINATION => 'Увольнение',
            self::VACATION => 'Отпуск',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }

    /** @return list<string> */
    public static function documentTypes(): array
    {
        return array_map(static fn(self $case): string => 'hr-order-' . $case->value, self::cases());
    }
}
