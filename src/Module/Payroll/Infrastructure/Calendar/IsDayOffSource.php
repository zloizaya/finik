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

namespace App\Module\Payroll\Infrastructure\Calendar;

use DateTimeImmutable;
use RuntimeException;

use function preg_replace;
use function sprintf;
use function strlen;

/**
 * Резервный источник isdayoff.ru (строка цифр по дням года).
 *
 * Запрос с `pre=1&holiday=1`: `0`/`4` — рабочий, `2` — сокращённый,
 * `8`/`9` — праздник, `1` — выходной/нерабочий (в будни трактуется как
 * праздник). Официальные праздники и переносы приходят из сервиса.
 */
final class IsDayOffSource extends AbstractProductionCalendarSource
{
    private const URL = 'https://isdayoff.ru/api/getdata?year=%d&cc=ru&pre=1&holiday=1';

    public function getName(): string
    {
        return 'isdayoff.ru';
    }

    public function fetch(int $year): array
    {
        $body = $this->get(sprintf(self::URL, $year), ['Accept' => 'text/plain']);
        $digits = preg_replace('/\s+/', '', $body) ?? '';
        $expected = $this->daysInYear($year);
        if (strlen($digits) !== $expected) {
            throw new RuntimeException(sprintf(
                'isdayoff.ru returned %d characters instead of %d for %d.',
                strlen($digits),
                $expected,
                $year,
            ));
        }

        $dates = $this->datesOfYear($year);
        $days = [];
        for ($i = 0; $i < $expected; $i++) {
            $date = $dates[$i];
            $digit = $digits[$i];
            $dayType = match ($digit) {
                '0', '4' => 'working',
                '2' => 'shortened',
                '8', '9' => 'holiday',
                '1' => (int) $date->format('N') >= 6 ? 'weekend' : 'holiday',
                default => (int) $date->format('N') >= 6 ? 'weekend' : 'holiday',
            };
            $days[] = $this->normalizeDay($year, $date, $dayType, null, null);
        }

        return $this->normalizeDays($year, $days);
    }
}
