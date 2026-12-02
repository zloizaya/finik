<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Enum;

use function array_map;

/**
 * Белый список целей для полей типа `reference`.
 */
enum DealCustomFieldReferenceTarget: string
{
    case User = 'user';
    case Counterparty = 'counterparty';
    case Project = 'project';
    case Contract = 'contract';
    case LegalEntity = 'legal_entity';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn(self $target): string => $target->value,
            self::cases(),
        );
    }
}
