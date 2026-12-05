<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Bizon365\Domain\Enum;

enum BizonWebinarType: string
{
    case LIVE = 'live';
    case AUTO = 'auto';

    /**
     * API Bizon возвращает `LiveWebinars` / `AutoWebinars`, но в выгрузках
     * встречаются и короткие значения. Неизвестный тип считаем вебинаром
     * в записи, чтобы не терять отчёт.
     */
    public static function fromApi(?string $value): self
    {
        return match (mb_strtolower(trim((string) $value))) {
            'live', 'livewebinars', 'вебинар' => self::LIVE,
            default => self::AUTO,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::LIVE => 'Живой вебинар',
            self::AUTO => 'Автовебинар',
        };
    }
}
