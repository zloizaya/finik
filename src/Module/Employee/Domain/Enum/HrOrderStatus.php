<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Enum;

enum HrOrderStatus: string
{
    case DRAFT = 'draft';
    case SIGNED = 'signed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Черновик',
            self::SIGNED => 'Подписан',
            self::CANCELLED => 'Отменён',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
