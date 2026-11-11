<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Enum;

/**
 * Группа стадии воронки: «в работе» (open), «успех» (won), «провал» (lost).
 */
enum DealStageGroup: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isClosed(): bool
    {
        return $this === self::Won || $this === self::Lost;
    }

    public function toDealStatus(): DealStatus
    {
        return DealStatus::from($this->value);
    }
}
