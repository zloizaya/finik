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

namespace App\Module\Bot\Application\Service;

use App\Module\Bot\Domain\ValueObject\ParsedCommand;
use App\Shared\Domain\Money\Rounding;

/**
 * Разбор сообщений бота (чистая функция: без БД, инфраструктуры и времени).
 *
 * Поддерживаются:
 * - команды: `/start`, `/help`, `/link <код>`, `/unlink`, `/balance [кошелёк]`,
 *   `/last [N]`, `/whoami`;
 * - свободный текст: «5000 такси», «-5000 такси», «+5000 клиент»,
 *   «5000,50 такси», «5 000,50 такси», «5к такси», «5к500 такси», «1,5к такси»;
 * - явные параметры: `/категория Транспорт`, `/кошелёк Сбер`,
 *   `/проект Ремонт`, `/дата 2026-10-01`.
 *
 * Знак `-` перед суммой = расход, `+` = доход; без знака — направление по
 * умолчанию. Суммы возвращаются целыми копейками: денежная арифметика
 * выполняется только целочисленно (округление — {@see Rounding::halfUp}).
 */
final class CommandParser
{
    public const COMMAND_START = 'start';
    public const COMMAND_HELP = 'help';
    public const COMMAND_LINK = 'link';
    public const COMMAND_UNLINK = 'unlink';
    public const COMMAND_BALANCE = 'balance';
    public const COMMAND_LAST = 'last';
    public const COMMAND_WHOAMI = 'whoami';

    public const TYPE_EXPENSE = 'expense';
    public const TYPE_INCOME = 'income';

    /** @var list<string> */
    private const COMMANDS = [
        self::COMMAND_START,
        self::COMMAND_HELP,
        self::COMMAND_LINK,
        self::COMMAND_UNLINK,
        self::COMMAND_BALANCE,
        self::COMMAND_LAST,
        self::COMMAND_WHOAMI,
    ];

    /**
     * Явные параметры: синоним без слеша → канонический ключ.
     *
     * @var array<string, string>
     */
    private const OPTION_ALIASES = [
        'категория' => 'category',
        'категорию' => 'category',
        'кат' => 'category',
        'cat' => 'category',
        'category' => 'category',
        'кошелек' => 'wallet',
        'кошелёк' => 'wallet',
        'кошель' => 'wallet',
        'wallet' => 'wallet',
        'проект' => 'project',
        'проекта' => 'project',
        'project' => 'project',
        'дата' => 'date',
        'date' => 'date',
    ];

    /** Разделители тысяч: неразрывный пробел, narrow NBSP, обычный пробел, подчёркивание. */
    private const THOUSANDS_SEPARATORS = ["\u{00A0}", "\u{202F}", ' ', '_'];

    private function __construct(
        private readonly string $defaultDirection,
    ) {
    }

    /**
     * Разбор сообщения.
     *
     * @param string $defaultDirection направление по умолчанию (`expense`/`income`)
     */
    public static function parse(string $text, string $defaultDirection = self::TYPE_EXPENSE): ParsedCommand
    {
        $direction = $defaultDirection === self::TYPE_INCOME ? self::TYPE_INCOME : self::TYPE_EXPENSE;

        return (new self($direction))->doParse($text);
    }

    private function doParse(string $text): ParsedCommand
    {
        $normalized = trim(str_replace(["\r\n", "\r"], "\n", $text));
        // Убираем упоминание бота: Telegram присылает «/start@finik_bot».
        $normalized = trim((string) preg_replace('/@\w+\b/u', '', $normalized));

        if ($normalized === '') {
            return ParsedCommand::command(self::COMMAND_HELP);
        }

        if (str_starts_with($normalized, '/')) {
            return $this->parseCommand($normalized);
        }

        return $this->parseTransaction($normalized);
    }

    private function parseCommand(string $text): ParsedCommand
    {
        $parts = preg_split('/\s+/u', $text) ?: [];
        $name = mb_strtolower(ltrim((string) array_shift($parts), '/'));

        // Неизвестная команда со слешем: если в остатке есть сумма («/5000 такси») —
        // это операция, иначе — подсказка по справке.
        if (!in_array($name, self::COMMANDS, true)) {
            $parsed = $this->parseTransaction($text);
            if ($parsed->isTransaction()) {
                return $parsed;
            }

            return ParsedCommand::command(self::COMMAND_HELP);
        }

        $arguments = [];
        foreach ($parts as $part) {
            if ($part !== '') {
                $arguments[] = $part;
            }
        }

        return ParsedCommand::command($name, $arguments);
    }

    private function parseTransaction(string $text): ParsedCommand
    {
        [$options, $rest] = $this->extractOptions($text);

        $money = $this->extractMoney($rest);
        if ($money === null) {
            return ParsedCommand::command(self::COMMAND_HELP);
        }

        [$amount, $offset, $length] = $money;

        $direction = $this->directionBefore($rest, $offset);
        $description = $this->descriptionAround($rest, $offset, $length);

        return new ParsedCommand(
            kind: ParsedCommand::KIND_TRANSACTION,
            amount: $amount,
            transactionType: $direction,
            description: $description === '' ? null : $description,
            categoryName: $options['category'] ?? null,
            walletName: $options['wallet'] ?? null,
            projectName: $options['project'] ?? null,
            date: $this->normalizeDate($options['date'] ?? null),
        );
    }

    /**
     * Вырезает `/параметр значение` из текста.
     *
     * Ключ параметра ищется только среди известных алиасов, поэтому «/10%» в
     * описании («скидка 10%») параметром не считается.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function extractOptions(string $text): array
    {
        $aliases = implode('|', array_keys(self::OPTION_ALIASES));
        $pattern = '~/(?:' . $aliases . ')(?![\p{L}\p{N}])~iu';

        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return [[], (string) preg_replace('~\s+~u', ' ', $text)];
        }

        $positions = [];
        foreach ($matches[0] as $match) {
            $positions[] = $match[1];
        }

        $options = [];
        $rest = '';
        $cursor = 0;
        $count = count($positions);

        for ($i = 0; $i < $count; ++$i) {
            $start = $positions[$i];
            $keyEnd = $start + strlen($matches[0][$i][0]);
            // Значение параметра идёт до следующего параметра или до конца строки.
            $valueEnd = $positions[$i + 1] ?? strlen($text);

            $rest .= substr($text, $cursor, $start - $cursor);

            $key = mb_strtolower(trim(substr($text, $start, $keyEnd - $start), '/'));
            $value = trim(substr($text, $keyEnd, $valueEnd - $keyEnd));

            $alias = self::OPTION_ALIASES[$key] ?? null;
            if ($alias !== null && $value !== '') {
                $options[$alias] = $value;
            }

            $cursor = $valueEnd;
        }

        $rest .= substr($text, $cursor);

        return [$options, (string) preg_replace('~\s+~u', ' ', $rest)];
    }

    /**
     * Первая денежная сумма в тексте.
     *
     * @return array{0: int, 1: int, 2: int}|null копейки, смещение, длина совпадения
     */
    private function extractMoney(string $text): ?array
    {
        // Обычная запись: 5000, 5 000,50, 5000.50 — с необязательным суффиксом «к».
        //
        // «К» — суффикс тысячи только когда оно оторвано от слова: «5к такси»,
        // «5к500». Кириллическая «к» внутри слова («-777 кофе») суффиксом НЕ
        // считается, иначе сумма умножалась бы на 1000, а из описания
        // пропадала бы первая буква.
        $plain = '~(?<![\p{L}\p{N}])(\d+(?:[ ,.]\d{3})*(?:[.,]\d{1,2})?)\s*([кkK](?![\p{L}]))?~u';

        if (preg_match($plain, $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $digits = $this->normalizeNumber($match[1][0]);
        if ($digits === null) {
            return null;
        }

        [$integer, $fraction] = $digits;
        $offset = $match[0][1];
        $length = strlen($match[0][0]);
        $isThousands = ($match[2][0] ?? '') !== '';

        if (!$isThousands) {
            $kopecks = (int) $integer * 100 + (int) str_pad($fraction, 2, '0');

            return [$kopecks, $offset, $length];
        }

        // Хвост после «к» — это рубли: «5к500» = 5000 + 500 = 5500 рублей.
        $tail = substr($text, $offset + $length);
        $tailMatch = preg_match('~^(\d{1,3})~u', $tail, $tailHit) === 1 ? $tailHit[1] : '';
        if ($tailMatch !== '') {
            $length += strlen($tailMatch);
            $tailKopecks = (int) $tailMatch * 100;
        } else {
            $tailKopecks = 0;
        }

        // «1,5к» — дробная часть задаёт сотые доли тысячи: 0,5к = 500 рублей.
        // Делитель — степень десяти, собираемся циклом: `10 **` даёт float,
        // а деньги в проекте считаются только целыми числами.
        $kopecks = (int) $integer * 1000 * 100;
        if ($fraction !== '') {
            $scale = $this->powerOfTen(mb_strlen($fraction));
            $kopecks += Rounding::halfUp((int) $fraction * 1000 * 100, $scale);
        }

        return [$kopecks + $tailKopecks, $offset, $length];
    }

    /**
     * Знак суммы: `-` перед цифрой — расход, `+` — доход, иначе — по умолчанию.
     */
    private function directionBefore(string $text, int $offset): string
    {
        $before = rtrim(substr($text, 0, $offset));
        if ($before === '') {
            return $this->defaultDirection;
        }

        $last = mb_substr($before, -1);

        return match ($last) {
            '-' => self::TYPE_EXPENSE,
            '+' => self::TYPE_INCOME,
            default => $this->defaultDirection,
        };
    }

    /**
     * Описание операции — текст без найденной суммы и без её знака.
     */
    private function descriptionAround(string $text, int $offset, int $length): string
    {
        $withoutAmount = substr_replace($text, ' ', $offset, $length);

        // Знак суммы уже учтён в направлении операции — из описания убираем.
        $prefix = rtrim(substr($withoutAmount, 0, max(0, $offset)));
        if ($prefix !== '' && in_array(mb_substr($prefix, -1), ['-', '+'], true)) {
            $withoutAmount = substr_replace($withoutAmount, ' ', strlen($prefix) - 1, 1);
        }

        return trim((string) preg_replace('~\s+~u', ' ', $withoutAmount));
    }

    /**
     * Нормализация числа к `[рубли, копейки]`.
     *
     * Последний разделитель считается дробным, предыдущие — разделителями
     * тысяч: «1 234,56» → ['1', '56'], «5.000» → ['5000', ''].
     *
     * @return array{0: string, 1: string}|null
     */
    private function normalizeNumber(string $raw): ?array
    {
        $normalized = $raw;
        foreach (self::THOUSANDS_SEPARATORS as $separator) {
            $normalized = str_replace($separator, '', $normalized);
        }

        $lastComma = mb_strrpos($normalized, ',');
        $lastDot = mb_strrpos($normalized, '.');

        if ($lastComma !== false && $lastDot !== false) {
            $decimalPosition = max($lastComma, $lastDot);
        } elseif ($lastComma !== false) {
            $decimalPosition = $lastComma;
        } elseif ($lastDot !== false) {
            // Точка — дробный знак, только если за ней 1–2 цифры («5.000» — тысячи).
            $after = mb_substr($normalized, $lastDot + 1);
            $decimalPosition = mb_strlen($after) === 1 || mb_strlen($after) === 2 ? $lastDot : null;
        } else {
            $decimalPosition = false;
        }

        if ($decimalPosition === false || $decimalPosition === null) {
            $integer = (string) preg_replace('/\D/u', '', $normalized);

            return $integer === '' ? null : [$integer, ''];
        }

        $integer = preg_replace('/\D/u', '', mb_substr($normalized, 0, $decimalPosition)) ?? '';
        $fraction = preg_replace('/\D/u', '', mb_substr($normalized, $decimalPosition + 1)) ?? '';

        return [$integer === '' ? '0' : $integer, $fraction];
    }

    /**
     * Дата из `/дата 2026-10-01`, `01.10.2026`, `2026/10/01`, «1 октября 2026».
     *
     * @return string|null `Y-m-d`
     */
    private function normalizeDate(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $value = trim($raw);

        if (preg_match('/^(\d{4})[-.\/](\d{1,2})[-.\/](\d{1,2})$/u', $value, $match) === 1) {
            return $this->buildDate($match[1], $match[2], $match[3]);
        }

        if (preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})$/u', $value, $match) === 1) {
            return $this->buildDate($match[3], $match[2], $match[1]);
        }

        if (preg_match('/^(\d{1,2})\s+([а-яё]+)\s*(\d{4})?$/iu', $value, $match) === 1) {
            $month = self::RUSSIAN_MONTHS[mb_strtolower($match[2])] ?? null;
            if ($month !== null) {
                // Год не указан — текущий по UTC (домен живёт в UTC).
                $year = ($match[3] ?? '') !== '' ? (int) $match[3] : (int) gmdate('Y');

                return $this->buildDate((string) $year, (string) $month, $match[1]);
            }
        }

        return null;
    }

    /** Степень десяти целым числом (0..9 — достаточно для копеек). */
    private function powerOfTen(int $exponent): int
    {
        $result = 1;
        for ($i = 0; $i < $exponent; ++$i) {
            $result *= 10;
        }

        return $result;
    }

    private function buildDate(string $year, string $month, string $day): ?string
    {
        $yearNumber = (int) $year;
        $monthNumber = (int) $month;
        $dayNumber = (int) $day;

        if (!checkdate($monthNumber, $dayNumber, $yearNumber)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $yearNumber, $monthNumber, $dayNumber);
    }

    /**
     * Русские названия месяцев (именительный и родительный падеж).
     *
     * @var array<string, int>
     */
    private const RUSSIAN_MONTHS = [
        'января' => 1, 'февраля' => 2, 'марта' => 3, 'апреля' => 4,
        'мая' => 5, 'июня' => 6, 'июля' => 7, 'августа' => 8,
        'сентября' => 9, 'октября' => 10, 'ноября' => 11, 'декабря' => 12,
        'январь' => 1, 'февраль' => 2, 'март' => 3, 'апрель' => 4,
        'май' => 5, 'июнь' => 6, 'июль' => 7, 'август' => 8,
        'сентябрь' => 9, 'октябрь' => 10, 'ноябрь' => 11, 'декабрь' => 12,
    ];
}