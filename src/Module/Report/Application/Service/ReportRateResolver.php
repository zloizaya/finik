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

namespace App\Module\Report\Application\Service;

use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;

/**
 * Локальная резолюция курсов отчёта: все курсы к базовой валюте загружаются
 * двумя запросами и комбинируются в PHP по тем же правилам, что и
 * `CurrencyService::getRate()` (прямой, затем обратный, затем кросс-курс через
 * общую базу). Редкие fallback-случаи (кросс-курс через валюту, не касающуюся
 * базовой) отдаются на `CurrencyService` — семантика совпадает, а кэш
 * `$resolved` отсекает повторные запросы. Без этого каждый день×валюта делал
 * 1–5 запросов к БД, и пересчёт валют при Nu=60k операций/год занимал ~1–2
 * секунды (это и было бутылочным горлышком после SQL-агрегации).
 */
final class ReportRateResolver
{
    /** @var array<string, list<CurrencyRate>> [currency:baseCurrency] => строки отсортированы: rateDate DESC, id DESC */
    private array $byPair = [];

    /** @var array<string, array{rate: int, inverted: bool}|null> */
    private array $resolved = [];

    public function __construct(
        private readonly CurrencyServiceInterface $currencyService,
        private readonly CurrencyRateRepositoryInterface $rateRepository,
        private readonly string $baseCurrency,
        private readonly DateTimeImmutable $onOrBefore,
    ) {
        /** @var list<CurrencyRate> $rows */
        $rows = $this->rateRepository->findPreloadRows($baseCurrency, $onOrBefore);

        foreach ($rows as $row) {
            $this->byPair[$row->getCurrency() . ':' . $row->getBaseCurrency()][] = $row;
        }

        foreach ($this->byPair as &$pairRows) {
            usort(
                $pairRows,
                static fn (CurrencyRate $a, CurrencyRate $b): int =>
                    [$b->getRateDate()->format('Y-m-d'), $b->getId() ?? 0]
                    <=> [$a->getRateDate()->format('Y-m-d'), $a->getId() ?? 0],
            );
        }
        unset($pairRows);
    }

    /**
     * Курс пары для пересчёта (или null, если курса нет).
     *
     * @return array{rate: int, inverted: bool}|null
     */
    public function resolve(string $from, string $to, DateTimeImmutable $date): ?array
    {
        $key = strtoupper($from) . ':' . strtoupper($to) . ':' . $date->format('Y-m-d');

        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }

        $direct = $this->directOrCross($from, $to, $date);

        if ($direct !== null) {
            return $this->resolved[$key] = ['rate' => $direct, 'inverted' => false];
        }

        $inverse = $this->directOrCross($to, $from, $date);

        if ($inverse !== null) {
            return $this->resolved[$key] = ['rate' => $inverse, 'inverted' => true];
        }

        // Fallback через сервис на случай кросс-курса через стороннюю базу
        // (в PHP-индексе таких строк нет: пары без baseCurrency не попали в preload).
        $rate = $this->currencyService->getRate($from, $to, $date);

        if ($rate !== null) {
            return $this->resolved[$key] = ['rate' => $rate, 'inverted' => false];
        }

        $inverseRate = $this->currencyService->getRate($to, $from, $date);

        if ($inverseRate !== null) {
            return $this->resolved[$key] = ['rate' => $inverseRate, 'inverted' => true];
        }

        $this->resolved[$key] = null;

        return null;
    }

    private function directOrCross(string $from, string $to, DateTimeImmutable $date): ?int
    {
        $direct = $this->latest($from, $to, $date);

        if ($direct !== null) {
            return $direct;
        }

        foreach ($this->commonBases($from, $to, $date) as $base) {
            $fromRate = $this->latest($from, $base, $date);
            $toRate = $this->latest($to, $base, $date);

            if ($fromRate === null || $toRate === null || $toRate <= 0) {
                continue;
            }

            $rate = Rounding::halfUp($fromRate * 100, $toRate);

            if ($rate > 0) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function commonBases(string $from, string $to, DateTimeImmutable $date): array
    {
        $fromBases = [];

        foreach ($this->byPair as $key => $rows) {
            [$currency] = explode(':', $key, 2);

            if ($currency !== $from) {
                continue;
            }

            foreach ($rows as $row) {
                if ($row->getRateDate() <= $date) {
                    $fromBases[$row->getBaseCurrency()] = true;
                }
            }
        }

        $toBases = [];

        foreach ($this->byPair as $key => $rows) {
            [$currency] = explode(':', $key, 2);

            if ($currency !== $to) {
                continue;
            }

            foreach ($rows as $row) {
                if ($row->getRateDate() <= $date) {
                    $toBases[$row->getBaseCurrency()] = true;
                }
            }
        }

        $common = array_keys(array_intersect($fromBases, $toBases));
        sort($common);

        return $common;
    }

    private function latest(string $currency, string $base, DateTimeImmutable $date): ?int
    {
        foreach ($this->byPair[$currency . ':' . $base] ?? [] as $rate) {
            if ($rate->getRateDate() <= $date) {
                return $rate->getRate();
            }
        }

        return null;
    }
}
