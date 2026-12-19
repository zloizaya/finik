<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Enum;

enum EmploymentContractStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case TERMINATED = 'terminated';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Черновик',
            self::ACTIVE => 'Действует',
            self::TERMINATED => 'Расторгнут',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
