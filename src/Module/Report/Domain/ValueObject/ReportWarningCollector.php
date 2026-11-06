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

namespace App\Module\Report\Domain\ValueObject;

use DateTimeImmutable;

use function array_key_exists;
use function strtoupper;

/**
 * Собирает суммы, которые не удалось пересчитать в базовую валюту.
 *
 * Отчёт считается по тем курсам, которые есть: непересчитанная сумма не входит
 * в итоги (в агрегат добавляется 0), но попадает в `warnings` ответа — иначе
 * «тихий» недобор активов или доходов невозможно заметить. Группировка по
 * паре валют и дате: одна строка на «нет курса JPY на 2026-09-10», сколько бы
 * операций за этот день не попало в отчёт.
 */
final class ReportWarningCollector
{
    /** Больше строк в ответе возвращать бессмысленно — ограничиваем объём. */
    public const MAX_ENTRIES = 50;

    /** @var array<string, array{currency: string, baseCurrency: string, date: string, amount: int, itemsCount: int}> */
    private array $entries = [];

    private bool $truncated = false;

    /** @var list<array{code: string, currency: string, baseCurrency: string, date: string, amount: int, itemsCount: int, truncated: bool}> */
    private array $customEntries = [];

    /**
     * Регистрирует непересчитанную сумму.
     *
     * @param int $itemsCount Сколько позиций отчёта относится к этой сумме.
     *        Для операции, у которой пересчитываются несколько полей (нетто,
     *        НДС, брутто), передаётся 1 для первого поля и 0 для остальных —
     *        иначе количество позиций в предупреждении будет завышено.
     */
    public function add(
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $date,
        int $amount,
        int $itemsCount = 1,
    ): void {
        $currency = strtoupper($currency);
        $baseCurrency = strtoupper($baseCurrency);
        $dateString = $date->format('Y-m-d');
        $key = $currency . ':' . $baseCurrency . ':' . $dateString;

        if (!array_key_exists($key, $this->entries)) {
            if (count($this->entries) >= self::MAX_ENTRIES) {
                $this->truncated = true;
                return;
            }
            $this->entries[$key] = [
                'currency' => $currency,
                'baseCurrency' => $baseCurrency,
                'date' => $dateString,
                'amount' => 0,
                'itemsCount' => 0,
            ];
        }

        $this->entries[$key]['amount'] += $amount;
        $this->entries[$key]['itemsCount'] += $itemsCount;
    }

    /**
     * Произвольное предупреждение отчёта (например, методологическое
     * ограничение EBITDA). Не участвует в группировке по курсам.
     */
    public function addCustom(
        string $code,
        string $currency,
        string $baseCurrency,
        DateTimeImmutable $date,
        int $amount = 0,
        int $itemsCount = 0,
    ): void {
        $this->customEntries[] = [
            'code' => $code,
            'currency' => strtoupper($currency),
            'baseCurrency' => strtoupper($baseCurrency),
            'date' => $date->format('Y-m-d'),
            'amount' => $amount,
            'itemsCount' => $itemsCount,
            'truncated' => false,
        ];
    }

    public function isEmpty(): bool
    {
        return $this->entries === [] && $this->customEntries === [];
    }

    /**
     * @return list<array{
     *     code: string,
     *     currency: string,
     *     baseCurrency: string,
     *     date: string,
     *     amount: int,
     *     itemsCount: int,
     *     truncated: bool
     * }>
     */
    public function toArray(): array
    {
        $result = [];
        foreach ($this->entries as $entry) {
            $result[] = [
                'code' => 'currency_rate_unavailable',
                'currency' => $entry['currency'],
                'baseCurrency' => $entry['baseCurrency'],
                'date' => $entry['date'],
                'amount' => $entry['amount'],
                'itemsCount' => $entry['itemsCount'],
                'truncated' => $this->truncated,
            ];
        }

        foreach ($this->customEntries as $entry) {
            $result[] = $entry;
        }

        return $result;
    }
}
