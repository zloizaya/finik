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

namespace App\Shared\Domain\Money;

use function abs;
use function array_filter;
use function array_keys;
use function array_reverse;
use function implode;
use function intdiv;
use function str_pad;

use const STR_PAD_LEFT;

/**
 * Сумма прописью по-русски: 1 234 567 → «один миллион двести тридцать четыре тысячи
 * пятьсот шестьдесят семь».
 *
 * Нужна печатным формам: в счёте на оплату сумма обязана дублироваться прописью.
 * Склонение согласуется по последнему разряду: `1 рубль`, `2 рубля`, `5 рублей`.
 */
final class MoneyInWords
{
    private const MINOR_UNITS = 100;

    /** @var array<int, string> */
    private const ONES = [
        '', 'один', 'два', 'три', 'четыре', 'пять', 'шесть', 'семь', 'восемь', 'девять',
        'десять', 'одиннадцать', 'двенадцать', 'тринадцать', 'четырнадцать', 'пятнадцать',
        'шестнадцать', 'семнадцать', 'восемнадцать', 'девятнадцать',
    ];

    /** @var array<int, array{string, string, string}> [одна, 2-4, 5+] */
    private const FEMININE = [
        1 => ['одна', 'две', 'пять'],
        2 => ['две', 'три', 'пять'],
    ];

    /** @var array<string, array{string, string, string}> [1, 2-4, 5+] */
    private const SCALES = [
        '' => ['', '', ''],
        'тысяча' => ['тысяча', 'тысячи', 'тысяч'],
        'миллион' => ['миллион', 'миллиона', 'миллионов'],
        'миллиард' => ['миллиард', 'миллиарда', 'миллиардов'],
    ];

    /** @var array<string, array{string, string, string}> [1, 2-4, 5+] */
    private const CURRENCY_FORMS = [
        'RUB' => ['рубль', 'рубля', 'рублей'],
        'USD' => ['доллар', 'доллара', 'долларов'],
        'EUR' => ['евро', 'евро', 'евро'],
        'KZT' => ['тенге', 'тенге', 'тенге'],
        'BYN' => ['белорусский рубль', 'белорусских рубля', 'белорусских рублей'],
    ];

    /**
     * Формы минорной единицы по тем кодам, где она названа отдельно от основной
     * («копейка», «цент»). Остальные валюты склоняются вместе с основной
     * единицей — см. {@see self::minorUnitWord()}.
     *
     * @var array<string, array{string, string, string}> [1, 2-4, 5+]
     */
    private const MINOR_UNIT_FORMS = [
        'RUB' => ['копейка', 'копейки', 'копеек'],
        'USD' => ['цент', 'цента', 'центов'],
    ];

    /**
     * Род названия минорной единицы: «копейка» — женский («две копейки»),
     * «цент» — мужской («двадцать один цент»). Число склоняется по названию,
     * которое идёт следом, поэтому род нужен здесь, а не в {@see self::pluralForm()}.
     *
     * @var array<string, string>
     */
    private const MINOR_UNIT_GENDER = [
        'RUB' => 'f',
        'USD' => 'm',
    ];

    /**
     * @param int $minorUnits сумма в копейках (учитывает знак)
     * @param string $currency ISO-код валюты; для неизвестного кода используется
     *        нейтральная форма «(код)»
     */
    public static function format(int $minorUnits, string $currency = 'RUB'): string
    {
        $negative = $minorUnits < 0;
        $major = intdiv(abs($minorUnits), self::MINOR_UNITS);
        $minor = abs($minorUnits) % self::MINOR_UNITS;

        // Валюты без русского названия (CBR-справочник пополняется кодами) прописи
        // не строятся вовсе: вместо них — число и код, иначе в документе появлялось
        // бы «ноль (XXX) один 1 (XXX minor units)».
        if (!isset(self::CURRENCY_FORMS[$currency])) {
            return ($negative ? '-' : '') . self::numericAmount($major, $minor) . ' ' . $currency;
        }

        $words = self::numberToWords($major) . ' ' . self::currencyWord($major, $currency);

        if ($minor > 0) {
            // Хвостовые нули в «копейках» не пишем: 5,00 ₽ → «пять рублей».
            //
            // Число склоняется по роду названия минорной единицы: «двадцать две
            // копейки», но «двадцать один цент». У части валют название отсутствует
            // («евро», «тенге») — тогда количество остаётся, а название не добавляется.
            $minorWord = self::minorUnitWord($minor, $currency);
            $words .= ' ' . self::numberToWords(
                $minor,
                (self::MINOR_UNIT_GENDER[$currency] ?? '') === 'f',
            );

            if ($minorWord !== '') {
                $words .= ' ' . $minorWord;
            }
        }

        return $negative ? 'минус ' . $words : $words;
    }

    /** Число с разделителем копеек: 0 → «0», 0.05 → «0,05». */
    private static function numericAmount(int $major, int $minor): string
    {
        if ($minor === 0) {
            return (string) $major;
        }

        return $major . ',' . str_pad((string) $minor, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Только числовая часть, без валюты — для плейсхолдера `amount.total_in_words`.
     *
     * @param bool $feminine женский род в разряде единиц («две», «пятьдесят одна»):
     *        нужен для копеек и разряда тысяч
     */
    public static function numberToWords(int $value, bool $feminine = false): string
    {
        if ($value === 0) {
            return 'ноль';
        }

        // Отрицательное число прописью не собирается (цикл идёт по положительным
        // разрядам) — без этой ветки вызывающий получил бы пустую строку.
        if ($value < 0) {
            return 'минус ' . self::numberToWords(-$value, $feminine);
        }

        $scales = array_keys(self::SCALES);
        // Индекс старшего разряда: 0 — единицы, 1 — тысячи, …
        $chunkIndex = 0;
        $words = [];

        while ($value > 0) {
            /** @var int<0, 999> $chunk Разряд по модулю меньше тысячи. */
            $chunk = $value % 1000;
            $value = intdiv($value, 1000);

            if ($chunk > 0) {
                $chunkWords = self::chunkToWords($chunk, $chunkIndex, $feminine);
                $scale = self::SCALES[$scales[$chunkIndex] ?? ''];
                $words[] = trim($chunkWords . ' ' . self::pluralForm($chunk, $scale));
            }

            ++$chunkIndex;
        }

        return implode(' ', array_reverse($words));
    }

    /**
     * @param int<0, 999> $chunk
     * @param bool $feminine разряд единиц женского рода — «две тысячи», «две копейки»
     */
    private static function chunkToWords(int $chunk, int $chunkIndex, bool $feminine = false): string
    {
        $hundreds = intdiv($chunk, 100);
        $tens = intdiv($chunk % 100, 10);
        $ones = $chunk % 10;
        $parts = [];

        if ($hundreds > 0) {
            $parts[] = self::HUNDREDS[$hundreds] ?? '';
        }

        if ($tens === 1) {
            // 10-19 не склоняются по родам: «одиннадцать копеек».
            $parts[] = self::ONES[$ones + 10];
        } elseif ($tens > 1) {
            $onesWord = $feminine ? self::feminineOnesWord($ones) : self::ONES[$ones];
            $parts[] = (self::TENS[$tens] ?? '') . ($ones > 0 ? ' ' . $onesWord : '');
        } elseif ($ones > 0) {
            $parts[] = ($feminine || $chunkIndex === 1)
                ? self::feminineOnesWord($ones)
                : self::ONES[$ones];
        }

        return implode(' ', array_filter($parts, static fn(string $part): bool => $part !== ''));
    }

    /**
     * Единичный разряд женского рода: 1 → «одна», 2 → «две».
     *
     * @param int<0, 9> $ones
     */
    private static function feminineOnesWord(int $ones): string
    {
        return self::FEMININE[$ones][0] ?? self::ONES[$ones];
    }

    /** @var array<int, string> */
    private const HUNDREDS = [
        1 => 'сто', 2 => 'двести', 3 => 'триста', 4 => 'четыреста', 5 => 'пятьсот',
        6 => 'шестьсот', 7 => 'семьсот', 8 => 'восемьсот', 9 => 'девятьсот',
    ];

    /** @var array<int, string> */
    private const TENS = [
        2 => 'двадцать', 3 => 'тридцать', 4 => 'сорок', 5 => 'пятьдесят',
        6 => 'шестьдесят', 7 => 'семьдесят', 8 => 'восемьдесят', 9 => 'девяносто',
    ];


    /** @param array{string, string, string} $forms [1, 2-4, 5+] */
    private static function pluralForm(int $count, array $forms): string
    {
        $mod100 = $count % 100;
        $mod10 = $count % 10;

        if ($mod100 >= 11 && $mod100 <= 14) {
            return $forms[2];
        }

        return match ($mod10) {
            1 => $forms[0],
            2, 3, 4 => $forms[1],
            default => $forms[2],
        };
    }

    private static function currencyWord(int $major, string $currency): string
    {
        $forms = self::CURRENCY_FORMS[$currency] ?? null;

        return $forms === null ? "({$currency})" : self::pluralForm($major, $forms);
    }

    private static function minorUnitWord(int $minor, string $currency): string
    {
        $forms = self::MINOR_UNIT_FORMS[$currency] ?? null;

        // Название отсутствует — количество уже выведено вызывающим кодом.
        return $forms === null ? '' : self::pluralForm($minor, $forms);
    }
}