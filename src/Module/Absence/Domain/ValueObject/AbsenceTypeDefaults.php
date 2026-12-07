<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\ValueObject;

use App\Module\Absence\Domain\Enum\AbsenceTypeCode;

/**
 * Базовый справочник типов отсутствий.
 *
 * Значения используются миграцией (таблица `absence_types` должна быть
 * заполнена и в production) и командой `db:seed`. Менять состав/подписи
 * можно только вместе с новой миграцией: уже применённая миграция должна
 * оставаться воспроизводимой.
 */
final class AbsenceTypeDefaults
{
    /**
     * @return list<array{code: string, name: string, color: string, sortOrder: int}>
     */
    public static function definitions(): array
    {
        return [
            [
                'code' => AbsenceTypeCode::Vacation->value,
                'name' => AbsenceTypeCode::Vacation->label(),
                'color' => AbsenceTypeCode::Vacation->defaultColor(),
                'sortOrder' => 10,
            ],
            [
                'code' => AbsenceTypeCode::SickLeave->value,
                'name' => AbsenceTypeCode::SickLeave->label(),
                'color' => AbsenceTypeCode::SickLeave->defaultColor(),
                'sortOrder' => 20,
            ],
            [
                'code' => AbsenceTypeCode::Other->value,
                'name' => AbsenceTypeCode::Other->label(),
                'color' => AbsenceTypeCode::Other->defaultColor(),
                'sortOrder' => 30,
            ],
        ];
    }
}
