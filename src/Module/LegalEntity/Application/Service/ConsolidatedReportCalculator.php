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

namespace App\Module\LegalEntity\Application\Service;

/**
 * Собирает консолидированный отчёт из поюридикционных строк: разбивку по
 * налоговым режимам, итоги и слияние предупреждений о недоступных курсах.
 *
 * Чистая функция без зависимостей — вся математика (группировка, суммирование,
 * merge warnings) покрывается unit-тестом.
 *
 * @phpstan-type EntityRow array{
 *     legalEntityId: int,
 *     name: string,
 *     taxRegime: string,
 *     taxRate: int|null,
 *     income: int,
 *     expense: int,
 *     profit: int,
 *     netChange: int,
 *     assets: int
 * }
 * @phpstan-type WarningRow array{
 *     code: string,
 *     currency: string,
 *     baseCurrency: string,
 *     date: string,
 *     amount: int,
 *     itemsCount: int,
 *     truncated: bool
 * }
 */
final class ConsolidatedReportCalculator
{
    /**
     * @param list<EntityRow> $entities строки по юрлицам (в порядке списка)
     * @param list<array<string, mixed>> $warnings предупреждения подотчётов
     * @return array{
     *     from: string,
     *     to: string,
     *     baseCurrency: string,
     *     entities: list<EntityRow>,
     *     byRegime: list<array{
     *         taxRegime: string,
     *         entities: int,
     *         income: int,
     *         expense: int,
     *         profit: int,
     *         netChange: int,
     *         assets: int
     *     }>,
     *     totals: array{entities: int, income: int, expense: int, profit: int, netChange: int, assets: int},
     *     warnings: list<array<string, mixed>>
     * }
     */
    public function calculate(
        string $from,
        string $to,
        string $baseCurrency,
        array $entities,
        array $warnings = [],
    ): array {
        $byRegime = [];
        $totals = [
            'entities' => count($entities),
            'income' => 0,
            'expense' => 0,
            'profit' => 0,
            'netChange' => 0,
            'assets' => 0,
        ];

        foreach ($entities as $row) {
            $regime = $row['taxRegime'];

            if (!isset($byRegime[$regime])) {
                $byRegime[$regime] = [
                    'taxRegime' => $regime,
                    'entities' => 0,
                    'income' => 0,
                    'expense' => 0,
                    'profit' => 0,
                    'netChange' => 0,
                    'assets' => 0,
                ];
            }

            $byRegime[$regime]['entities']++;
            foreach (['income', 'expense', 'profit', 'netChange', 'assets'] as $field) {
                $byRegime[$regime][$field] += $row[$field];
                $totals[$field] += $row[$field];
            }
        }

        // Режимы — в детерминированном порядке: по имени режима (как строки
        // списка — по id), чтобы ответ не «прыгал» между запросами.
        ksort($byRegime);

        return [
            'from' => $from,
            'to' => $to,
            'baseCurrency' => $baseCurrency,
            'entities' => $entities,
            'byRegime' => array_values($byRegime),
            'totals' => $totals,
            'warnings' => $this->mergeWarnings($warnings),
        ];
    }

    /**
     * Сливает предупреждения подотчётов: одна строка на «пару валют + дату»,
     * суммы и количества позиций складываются, truncated — «хотя бы один».
     *
     * Иначе одно и то же отсутствие курса повторилось бы по разу на каждое
     * юрлицо.
     *
     * @param list<array<string, mixed>> $warnings
     * @return list<WarningRow>
     */
    private function mergeWarnings(array $warnings): array
    {
        /** @var array<string, WarningRow> $merged */
        $merged = [];

        foreach ($warnings as $warning) {
            $code = isset($warning['code']) && is_string($warning['code']) ? $warning['code'] : '';
            $currency = isset($warning['currency']) && is_string($warning['currency']) ? $warning['currency'] : '';
            $baseCurrency = isset($warning['baseCurrency']) && is_string($warning['baseCurrency']) ? $warning['baseCurrency'] : '';
            $date = isset($warning['date']) && is_string($warning['date']) ? $warning['date'] : '';
            $amount = isset($warning['amount']) && is_int($warning['amount']) ? $warning['amount'] : 0;
            $itemsCount = isset($warning['itemsCount']) && is_int($warning['itemsCount']) ? $warning['itemsCount'] : 0;
            $truncated = !empty($warning['truncated']);

            $key = $code . ':' . $currency . ':' . $baseCurrency . ':' . $date;

            if (isset($merged[$key])) {
                $merged[$key]['amount'] += $amount;
                $merged[$key]['itemsCount'] += $itemsCount;
                $merged[$key]['truncated'] = $merged[$key]['truncated'] || $truncated;
                continue;
            }

            $merged[$key] = [
                'code' => $code,
                'currency' => $currency,
                'baseCurrency' => $baseCurrency,
                'date' => $date,
                'amount' => $amount,
                'itemsCount' => $itemsCount,
                'truncated' => $truncated,
            ];
        }

        return array_values($merged);
    }
}
