<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Enum;

/**
 * Базовые коды типов отсутствий.
 *
 * Справочник расширяемый: администратор может заводить собственные типы,
 * но эти три кода создаются миграцией и `db:seed`, поэтому должны оставаться
 * стабильными.
 */
enum AbsenceTypeCode: string
{
    case Vacation = 'vacation';
    case SickLeave = 'sick_leave';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Vacation => 'Отпуск',
            self::SickLeave => 'Больничный',
            self::Other => 'Иное',
        };
    }

    public function defaultColor(): string
    {
        return match ($this) {
            self::Vacation => '#4CAF50',
            self::SickLeave => '#F44336',
            self::Other => '#9E9E9E',
        };
    }
}
