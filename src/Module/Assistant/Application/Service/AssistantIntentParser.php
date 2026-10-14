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

namespace App\Module\Assistant\Application\Service;

use App\Module\Assistant\Domain\ValueObject\ParsedIntent;
use DateTimeImmutable;
use DateTimeZone;

use function array_keys;
use function implode;

/**
 * Детерминированный разбор вопроса ассистента (без LLM).
 *
 * Чистый класс: текст → намерение + период + предмет. Распознаются шесть
 * намерений (см. INTENTS); период по умолчанию — последние 30 дней; вопрос
 * без распознанного намерения возвращает null (вызывающая сторона бросает
 * исключение с подсказкой).
 */
final class AssistantIntentParser
{
    /** Намерения в порядке приоритета не требуется — порядок задан в matchIntent(). */
    public const INTENTS = [
        'spend_by_category',
        'receivables',
        'forecast',
        'top_counterparties',
        'anomalies',
        'balances',
    ];

    /** Префиксы русских месяцев (ключ — начало слова после «за»/«в»). */
    private const MONTHS = [
        'январ' => 1,
        'феврал' => 2,
        'март' => 3,
        'апрел' => 4,
        'ма' => 5, // май/мая/мае — после «март», иначе перехватит «март»
        'июн' => 6,
        'июл' => 7,
        'август' => 8,
        'сентябр' => 9,
        'октябр' => 10,
        'ноябр' => 11,
        'декабр' => 12,
    ];

    public function parse(string $question): ?ParsedIntent
    {
        $q = mb_strtolower(trim($question));
        $q = (string) preg_replace('~[?!,;:]+~u', ' ', $q);
        $q = trim((string) preg_replace('~\s+~u', ' ', $q));

        if ($q === '') {
            return null;
        }

        $name = $this->matchIntent($q);
        if ($name === null) {
            return null;
        }

        [$from, $to] = $this->extractPeriod($q);

        $subject = $this->extractSubject($this->stripPeriodPhrases($q));

        return new ParsedIntent($name, $from, $to, $subject);
    }

    private function matchIntent(string $q): ?string
    {
        // Порядок важен: специфичные намерения раньше общих.
        if (str_contains($q, 'аномал') || str_contains($q, 'подозрительн') || str_contains($q, 'всплеск')) {
            return 'anomalies';
        }

        if (str_contains($q, 'разрыв') || str_contains($q, 'прогноз')) {
            return 'forecast';
        }

        if (
            str_contains($q, 'дебитор')
            || str_contains($q, 'нам должен')
            || str_contains($q, 'нам должны')
            || str_contains($q, 'кто должен')
        ) {
            return 'receivables';
        }

        $isCmp = str_contains($q, 'контрагент')
            || str_contains($q, 'поставщик')
            || str_contains($q, 'покупател');
        if ($isCmp && (str_contains($q, 'топ') || str_contains($q, 'крупнейш') || str_contains($q, 'лучш'))) {
            return 'top_counterparties';
        }

        if (
            str_contains($q, 'остатк')
            || str_contains($q, 'сколько денег')
            || (str_contains($q, 'баланс') && !str_contains($q, 'балансов'))
        ) {
            return 'balances';
        }

        if (
            str_contains($q, 'потрат')
            || str_contains($q, 'расход')
            || str_contains($q, 'трат')
            || str_contains($q, 'в категории')
        ) {
            return 'spend_by_category';
        }

        return null;
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private function extractPeriod(string $q): array
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));

        // Диапазон: «с 01.09.2026 по 30.09.2026», «01.09.2026-30.09.2026».
        if (preg_match('~(\d{2}\.\d{2}\.\d{4})\s*(?:по|до|-|—)\s*(\d{2}\.\d{2}\.\d{4})~u', $q, $m) === 1) {
            $from = $this->parseRuDate($m[1]);
            $to = $this->parseRuDate($m[2]);
            if ($from !== null && $to !== null) {
                if ($from > $to) {
                    [$from, $to] = [$to, $from];
                }

                return [$from, $to];
            }
        }

        // Месяц: «за январь 2026», «в январе».
        $monthPattern = '~(?:за|в)\s+(' . implode('|', array_keys(self::MONTHS)) . ')\w*\s*(\d{4})?~u';
        if (preg_match($monthPattern, $q, $m) === 1) {
            $month = self::MONTHS[$m[1]];
            $year = isset($m[2]) ? (int) $m[2] : (int) $today->format('Y');
            if ($year >= 1970 && $year <= 2100) {
                $from = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC'));

                return [$from, $from->modify('last day of')];
            }
        }

        // «за 2026 год».
        if (preg_match('~за\s+(\d{4})\s*год~u', $q, $m) === 1) {
            $year = (int) $m[1];

            return [
                new DateTimeImmutable($year . '-01-01', new DateTimeZone('UTC')),
                new DateTimeImmutable($year . '-12-31', new DateTimeZone('UTC')),
            ];
        }

        // «за год» — последние 365 дней.
        if (str_contains($q, 'за год')) {
            return [$today->modify('-365 days'), $today];
        }

        // «за N дней/дня/день».
        if (preg_match('~за\s+(\d+)\s*дн~u', $q, $m) === 1) {
            $days = max(1, min(365, (int) $m[1]));

            return [$today->modify('-' . $days . ' days'), $today];
        }

        // Относительные периоды — до общих «за неделю»/«за месяц», иначе
        // «недел»/«месяц» в тексте перехватываются более общими правилами.

        // «в этом месяце», «в текущем месяце» — с 1-го числа до сегодня.
        if (preg_match('~(?:в|за)\s+(?:этом|текущем)\s+месяц~u', $q) === 1) {
            $from = new DateTimeImmutable('first day of this month', new DateTimeZone('UTC'));

            return [$from, $today];
        }

        // «в прошлом месяце» — предыдущий календарный месяц целиком.
        if (preg_match('~(?:в|за)\s+прошлом\s+месяц~u', $q) === 1) {
            $from = new DateTimeImmutable('first day of last month', new DateTimeZone('UTC'));

            return [$from, $from->modify('last day of')];
        }

        // «с начала года», «в этом году», «за этот год» — с 1 января до сегодня.
        if (preg_match('~(?:с\s+начала\s+года|(?:в|за)\s+(?:этом|текущем|прошлом)\s+год|за\s+этот\s+год)~u', $q) === 1) {
            $year = str_contains($q, 'прошлом год') ? (int) $today->format('Y') - 1 : (int) $today->format('Y');

            return [
                new DateTimeImmutable($year . '-01-01', new DateTimeZone('UTC')),
                $year === (int) $today->format('Y') ? $today : new DateTimeImmutable($year . '-12-31', new DateTimeZone('UTC')),
            ];
        }

        // «за неделю».
        if (str_contains($q, 'недел')) {
            return [$today->modify('-7 days'), $today];
        }

        // «за месяц» — последние 30 дней (календарный месяц однозначно не указать).
        if (str_contains($q, 'за месяц')) {
            return [$today->modify('-30 days'), $today];
        }

        // «за 2026-09» / «за 2026.09».
        if (preg_match('~за\s+(\d{4})[-./](\d{1,2})(?!\d)~u', $q, $m) === 1) {
            $month = (int) $m[2];
            $year = (int) $m[1];
            if ($month >= 1 && $month <= 12 && $year >= 1970 && $year <= 2100) {
                $from = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC'));

                return [$from, $from->modify('last day of')];
            }
        }

        // Дефолт: последние 30 дней.
        return [$today->modify('-30 days'), $today];
    }

    /**
     * Вырезает описания периода, чтобы они не попадали в предмет вопроса.
     *
     * Без этого «на этой неделе потратили на аренду» давало предмет
     * «этой неделе потратили на аренду»: разбор предмета шёл по всему
     * тексту, а фраза периода начинается с того же «на».
     */
    private function stripPeriodPhrases(string $q): string
    {
        $month = implode('|', array_keys(self::MONTHS));
        $patterns = [
            '~\s*с\s+\d{2}\.\d{2}\.\d{4}\s*(?:по|до|-|—)\s*\d{2}\.\d{2}\.\d{4}~u',
            '~\s*(?:за|в)\s+\d{4}[-./]\d{1,2}(?!\d)~u',
            '~\s*(?:за|в)\s+\d{4}\s*год~u',
            '~\s*(?:в|за)\s+(?:этом|текущем)\s+месяц\w*~u',
            '~\s*(?:в|за)\s+прошлом\s+месяц\w*~u',
            '~\s*(?:в|за)\s+(?:этом|текущем|прошлом)\s+год\w*~u',
            '~\s*с\s+начала\s+года~u',
            '~\s*за\s+этот\s+год~u',
            '~\s*(?:на|за)\s+(?:эту|этой|текущую|прошлую|прошлой)\s+недел\w*~u',
            '~\s*за\s+год~u',
            '~\s*за\s+месяц~u',
            '~\s*за\s+\d+\s*дн\w*~u',
            '~\s*(?:за|в)\s+(?:' . $month . ')\w*(?:\s+\d{4})?~u',
        ];

        foreach ($patterns as $pattern) {
            $q = (string) preg_replace($pattern, ' ', $q);
        }

        return trim((string) preg_replace('~\s+~u', ' ', $q));
    }

    private function extractSubject(string $q): ?string
    {
        // «в категории Аренда», затем «на аренду» (до «за период» или конца).
        // Обрыв — на «за период», «в <период>» («в январе», «в 2026») или конце строки.
        foreach (['~в\s+категории\s+(.+?)(?:\s+за\s|\s+в\s+|\s*$)~u', '~на\s+(.+?)(?:\s+за\s|\s+в\s+|\s*$)~u'] as $pattern) {
            if (preg_match($pattern, $q, $m) === 1) {
                $subject = mb_strtolower(trim($m[1]));
                $subject = rtrim($subject, '.,');
                if ($subject !== '') {
                    return mb_substr($subject, 0, 60);
                }
            }
        }

        return null;
    }

    private function parseRuDate(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!d.m.Y', $value);

        return $date === false ? null : $date;
    }
}
