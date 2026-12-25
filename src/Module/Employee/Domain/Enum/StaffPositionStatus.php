<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Enum;

enum StaffPositionStatus: string
{
    case ACTIVE = 'active';
    case ARCHIVED = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Активна',
            self::ARCHIVED => 'В архиве',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
