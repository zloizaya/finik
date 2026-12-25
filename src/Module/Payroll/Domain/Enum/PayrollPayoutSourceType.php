<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Enum;

enum PayrollPayoutSourceType: string
{
    case PAYROLL = 'payroll';
    case VACATION = 'vacation';
    case BENEFIT = 'benefit';
    case SEVERANCE = 'severance';

    public function label(): string
    {
        return match ($this) {
            self::PAYROLL => 'Начисление',
            self::VACATION => 'Отпускные',
            self::BENEFIT => 'Пособие',
            self::SEVERANCE => 'Расчёт при увольнении',
        };
    }
}
