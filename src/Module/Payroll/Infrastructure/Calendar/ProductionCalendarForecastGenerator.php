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
use DateTimeZone;

use function sprintf;

/**
 * Прогнозный производственный календарь РФ по ТК РФ на будущий год:
 * Пн–Пт рабочие по 8 ч, Сб–Вс выходные; фиксированные нерабочие праздники
 * 1–8 января, 23 февраля, 8 марта, 1 мая, 9 мая, 12 июня, 4 ноября;
 * переносы выходных не учитываются.
 */
final class ProductionCalendarForecastGenerator
{
    /** @var array<string, string> */
    private const FIXED_HOLIDAYS = [
        '01-01' => 'Новогодние каникулы',
        '01-02' => 'Новогодние каникулы',
        '01-03' => 'Новогодние каникулы',
        '01-04' => 'Новогодние каникулы',
        '01-05' => 'Новогодние каникулы',
        '01-06' => 'Новогодние каникулы',
        '01-07' => 'Рождество Христово',
        '01-08' => 'Новогодние каникулы',
        '02-23' => 'День защитника Отечества',
        '03-08' => 'Международный женский день',
        '05-01' => 'Праздник Весны и Труда',
        '05-09' => 'День Победы',
        '06-12' => 'День России',
        '11-04' => 'День народного единства',
    ];

    /**
     * @return list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}>
     */
    public function generate(int $year): array
    {
        $days = [];
        $cursor = DateTimeImmutable::createFromFormat('!Y-m-d', sprintf('%04d-01-01', $year), new DateTimeZone('UTC'));
        if ($cursor === false) {
            return [];
        }
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', sprintf('%04d-12-31', $year), new DateTimeZone('UTC'));
        if ($end === false) {
            return [];
        }

        while ($cursor <= $end) {
            $monthDay = $cursor->format('m-d');
            if (isset(self::FIXED_HOLIDAYS[$monthDay])) {
                $days[] = [
                    'date' => $cursor,
                    'dayType' => 'holiday',
                    'hours' => 0.0,
                    'note' => self::FIXED_HOLIDAYS[$monthDay],
                ];
            } elseif ((int) $cursor->format('N') >= 6) {
                $days[] = [
                    'date' => $cursor,
                    'dayType' => 'weekend',
                    'hours' => 0.0,
                    'note' => null,
                ];
            } else {
                $days[] = [
                    'date' => $cursor,
                    'dayType' => 'working',
                    'hours' => 8.0,
                    'note' => null,
                ];
            }
            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }
}
