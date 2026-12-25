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

namespace App\Module\MoyskladImport\Application\Mapper;

use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;

use function abs;
use function is_finite;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function round;
use function sprintf;
use function trim;

final class MoyskladMoneyConverter
{
    public const MAX_SAFE_INTEGER = 9007199254740991;

    public static function rublesToKopecks(mixed $value): int
    {
        if (is_int($value) || is_float($value)) {
            $rubles = (float) $value;
        } elseif (is_string($value) && is_numeric(trim($value))) {
            $rubles = (float) trim($value);
        } else {
            throw new MoyskladMappingException('Сумма МойСклад должна быть числом.');
        }

        if (!is_finite($rubles)) {
            throw new MoyskladMappingException('Сумма МойСклад должна быть конечным числом.');
        }

        $kopecks = (int) round($rubles * 100);
        if (abs($kopecks) > self::MAX_SAFE_INTEGER) {
            throw new MoyskladMappingException(sprintf('Сумма МойСклад вне безопасного диапазона: %s.', (string) $value));
        }

        return $kopecks;
    }

    public static function apiMoneyToKopecks(mixed $value): int
    {
        if (is_int($value) || is_float($value)) {
            $minor = (float) $value;
        } elseif (is_string($value) && is_numeric(trim($value))) {
            $minor = (float) trim($value);
        } else {
            throw new MoyskladMappingException('Сумма МойСклад должна быть числом.');
        }

        if (!is_finite($minor)) {
            throw new MoyskladMappingException('Сумма МойСклад должна быть конечным числом.');
        }

        $kopecks = (int) round($minor);
        if (abs($kopecks) > self::MAX_SAFE_INTEGER) {
            throw new MoyskladMappingException(sprintf('Сумма МойСклад вне безопасного диапазона: %s.', (string) $value));
        }

        return $kopecks;
    }
}
