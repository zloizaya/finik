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
use SimpleXMLElement;
use Throwable;

use function is_numeric;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function preg_match;
use function simplexml_load_string;
use function sprintf;
use function trim;

/**
 * Официальный XML-календарь xmlcalendar.ru (Россия).
 *
 * Формат: `<calendar year="YYYY"><holidays><holiday id title/></holidays>
 * <days><day d="MM.DD" t="1|2" h="id" f="MM.DD"/></days></calendar>`.
 * Обычные дни (Пн–Пт рабочие, Сб–Вс выходные) восстанавливаются по календарю,
 * исключительные дни переопределяются: `t=1` — нерабочий (с `h` — праздник,
 * с `f` — перенесённый выходной), `t=2` — сокращённый рабочий день.
 */
final class XmlCalendarRuSource extends AbstractProductionCalendarSource
{
    private const URL = 'https://xmlcalendar.ru/data/ru/%d/calendar.xml';

    public function getName(): string
    {
        return 'xmlcalendar.ru';
    }

    public function fetch(int $year): array
    {
        $body = $this->get(sprintf(self::URL, $year), ['Accept' => 'application/xml']);
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($body);
        } catch (Throwable) {
            $xml = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        if (!$xml instanceof SimpleXMLElement) {
            throw new RuntimeException('xmlcalendar.ru returned invalid XML.');
        }

        $rootYear = (int) ($xml['year'] ?? 0);
        if ($rootYear !== 0 && $rootYear !== $year) {
            throw new RuntimeException(sprintf('xmlcalendar.ru returned year %d instead of %d.', $rootYear, $year));
        }

        $holidayTitles = [];
        foreach ($xml->holidays->holiday ?? [] as $holiday) {
            /** @var SimpleXMLElement $holiday */
            $id = trim((string) ($holiday['id'] ?? ''));
            if ($id !== '') {
                $holidayTitles[$id] = trim((string) ($holiday['title'] ?? ''));
            }
        }

        $overrides = [];
        foreach ($xml->days->day ?? [] as $node) {
            /** @var SimpleXMLElement $node */
            $rawDate = trim((string) ($node['d'] ?? ''));
            if (preg_match('/^(\d{1,2})\.(\d{1,2})$/', $rawDate, $matches) !== 1) {
                throw new RuntimeException(sprintf('xmlcalendar.ru returned invalid day "%s".', $rawDate));
            }
            $month = (int) $matches[1];
            $day = (int) $matches[2];
            $date = $this->makeDate($year, $month, $day);
            $type = trim((string) ($node['t'] ?? ''));
            $holidayId = trim((string) ($node['h'] ?? ''));
            $transfer = trim((string) ($node['f'] ?? ''));

            if ($type === '2') {
                $overrides[$date->format('Y-m-d')] = [
                    'dayType' => 'shortened',
                    'hours' => 7.0,
                    'note' => null,
                ];
                continue;
            }

            if ($type === '1') {
                if ($holidayId !== '') {
                    $overrides[$date->format('Y-m-d')] = [
                        'dayType' => 'holiday',
                        'hours' => 0.0,
                        'note' => $holidayTitles[$holidayId] ?? null,
                    ];
                } elseif ($transfer !== '') {
                    $overrides[$date->format('Y-m-d')] = [
                        'dayType' => 'weekend',
                        'hours' => 0.0,
                        'note' => null,
                    ];
                } else {
                    $isWeekend = (int) $date->format('N') >= 6;
                    $overrides[$date->format('Y-m-d')] = [
                        'dayType' => $isWeekend ? 'weekend' : 'holiday',
                        'hours' => 0.0,
                        'note' => null,
                    ];
                }
                continue;
            }

            if ($type !== '' && !is_numeric($type)) {
                throw new RuntimeException(sprintf('xmlcalendar.ru returned unknown day type "%s".', $type));
            }
        }

        return $this->buildFullYear($year, static function (DateTimeImmutable $date) use ($overrides): array {
            $key = $date->format('Y-m-d');
            if (isset($overrides[$key])) {
                return $overrides[$key];
            }
            $dayOfWeek = (int) $date->format('N');
            if ($dayOfWeek >= 6) {
                return ['dayType' => 'weekend', 'hours' => 0.0, 'note' => null];
            }

            return ['dayType' => 'working', 'hours' => 8.0, 'note' => null];
        });
    }
}
