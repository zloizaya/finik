<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Enum;

enum EmploymentContractType: string
{
    case MAIN = 'main';
    case PART_TIME = 'part_time';
    case CONTRACTOR = 'contractor';

    public function label(): string
    {
        return match ($this) {
            self::MAIN => 'Основной',
            self::PART_TIME => 'Совместительство',
            self::CONTRACTOR => 'Договор ГПХ',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
