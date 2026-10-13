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

/**
 * Результат прогноза кассовых разрывов на горизонт.
 */
final readonly class ForecastResult
{
    /**
     * @param list<ForecastDay>     $days
     * @param list<ForecastCulprit> $culprits События дня первого разрыва
     * @param list<array{code: string, currency: string, baseCurrency: string, date: string, amount: int, itemsCount: int, truncated: bool}> $warnings
     *        Непересчитанные суммы (нет курса на дату) — как в прочих отчётах
     */
    public function __construct(
        public string $from,
        public string $to,
        public ?int $walletId,
        public int $horizon,
        public array $days,
        public ?string $firstNegativeDate,
        public int $minBalance,
        public array $culprits,
        public string $baseCurrency,
        public array $warnings = [],
    ) {
    }

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     walletId: int|null,
     *     horizon: int,
     *     days: list<array{
     *         date: string,
     *         openingBalance: int,
     *         inflow: int,
     *         outflow: int,
     *         closingBalance: int,
     *         riskLevel: string
     *     }>,
     *     firstNegativeDate: string|null,
     *     minBalance: int,
     *     culprits: list<array{date: string, source: string, entityType: string, entityId: int, amount: int}>,
     *     baseCurrency: string,
     *     warnings: list<array{code: string, currency: string, baseCurrency: string, date: string, amount: int, itemsCount: int, truncated: bool}>
     * }
     */
    public function toArray(): array
    {
        $days = [];
        foreach ($this->days as $day) {
            $days[] = $day->toArray();
        }

        $culprits = [];
        foreach ($this->culprits as $culprit) {
            $culprits[] = $culprit->toArray();
        }

        return [
            'from' => $this->from,
            'to' => $this->to,
            'walletId' => $this->walletId,
            'horizon' => $this->horizon,
            'days' => $days,
            'firstNegativeDate' => $this->firstNegativeDate,
            'minBalance' => $this->minBalance,
            'culprits' => $culprits,
            'baseCurrency' => $this->baseCurrency,
            'warnings' => $this->warnings,
        ];
    }
}
