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

namespace App\Tests\Unit\LegalEntity;

use App\Module\LegalEntity\Application\Service\ConsolidatedReportCalculator;
use Codeception\Test\Unit;

use function array_merge;

/**
 * Этап N4: чистая математика консолидированного отчёта — группировка по
 * налоговым режимам, итоги и слияние предупреждений о курсах.
 */
final class ConsolidatedReportCalculatorTest extends Unit
{
    private ConsolidatedReportCalculator $calculator;

    protected function _before(): void
    {
        $this->calculator = new ConsolidatedReportCalculator();
    }

    public function testGroupsByRegimeAndSumsTotals(): void
    {
        $result = $this->calculator->calculate(
            '2026-01-01',
            '2026-03-31',
            'RUB',
            [
                $this->row(1, 'ООО Альфа', 'usn_income', 100, 40, 60, 60, 500),
                $this->row(2, 'ООО Бета', 'usn_income', 200, 50, 150, 150, 300),
                $this->row(3, 'ИП Гамма', 'osno', 700, 600, 100, 100, 900),
            ],
        );

        $this->assertSame('2026-01-01', $result['from']);
        $this->assertSame('2026-03-31', $result['to']);
        $this->assertSame('RUB', $result['baseCurrency']);

        // Порядок режимов детерминированный (ksort по имени режима).
        $this->assertSame(['osno', 'usn_income'], array_column($result['byRegime'], 'taxRegime'));

        $regimes = $result['byRegime'];
        $this->assertSame(1, $regimes[0]['entities']);
        $this->assertSame(700, $regimes[0]['income']);
        $this->assertSame(600, $regimes[0]['expense']);
        $this->assertSame(100, $regimes[0]['profit']);
        $this->assertSame(900, $regimes[0]['assets']);

        $this->assertSame(2, $regimes[1]['entities']);
        $this->assertSame(300, $regimes[1]['income']);
        $this->assertSame(90, $regimes[1]['expense']);
        $this->assertSame(210, $regimes[1]['profit']);
        $this->assertSame(210, $regimes[1]['netChange']);
        $this->assertSame(800, $regimes[1]['assets']);

        $this->assertSame(3, $result['totals']['entities']);
        $this->assertSame(1000, $result['totals']['income']);
        $this->assertSame(690, $result['totals']['expense']);
        $this->assertSame(310, $result['totals']['profit']);
        $this->assertSame(310, $result['totals']['netChange']);
        $this->assertSame(1700, $result['totals']['assets']);

        // Строки юрлиц отдаются как есть (в порядке подачи).
        $this->assertCount(3, $result['entities']);
        $this->assertSame('ООО Альфа', $result['entities'][0]['name']);
    }

    public function testEmptyEntitiesGiveZeroTotals(): void
    {
        $result = $this->calculator->calculate('2026-01-01', '2026-01-31', 'USD', []);

        $this->assertSame([], $result['byRegime']);
        $this->assertSame([], $result['warnings']);
        $this->assertSame(
            ['entities' => 0, 'income' => 0, 'expense' => 0, 'profit' => 0, 'netChange' => 0, 'assets' => 0],
            $result['totals'],
        );
        $this->assertSame('USD', $result['baseCurrency']);
    }

    public function testMergeWarningsSumsDuplicates(): void
    {
        $warning = [
            'code' => 'currency_rate_unavailable',
            'currency' => 'USD',
            'baseCurrency' => 'RUB',
            'date' => '2026-02-14',
            'amount' => 5000,
            'itemsCount' => 2,
            'truncated' => false,
        ];

        $result = $this->calculator->calculate(
            '2026-01-01',
            '2026-03-31',
            'RUB',
            [],
            [
                $warning,
                array_merge($warning, ['amount' => 1500, 'itemsCount' => 3]),
                // Другая дата — отдельная строка.
                array_merge($warning, ['date' => '2026-03-01', 'amount' => 100, 'truncated' => true]),
            ],
        );

        $warnings = $result['warnings'];
        $this->assertCount(2, $warnings);

        // Суммы слились, truncated — «хотя бы один».
        $first = $warnings[0];
        $this->assertSame('2026-02-14', $first['date']);
        $this->assertSame(6500, $first['amount']);
        $this->assertSame(5, $first['itemsCount']);
        $this->assertFalse($first['truncated']);

        $second = $warnings[1];
        $this->assertSame('2026-03-01', $second['date']);
        $this->assertSame(100, $second['amount']);
        $this->assertTrue($second['truncated']);
    }

    public function testMergeWarningsSkipsMalformedRows(): void
    {
        $result = $this->calculator->calculate(
            '2026-01-01',
            '2026-01-31',
            'RUB',
            [],
            // Плохие строки не роняют отчёт: не-массивы и пустые ключи.
            [['unexpected' => true]],
        );

        $this->assertCount(1, $result['warnings']);
        $this->assertSame('', $result['warnings'][0]['code']);
        $this->assertSame(0, $result['warnings'][0]['amount']);
    }

    /**
     * @return array<string, int|string>
     */
    private function row(
        int $id,
        string $name,
        string $regime,
        int $income,
        int $expense,
        int $profit,
        int $netChange,
        int $assets,
    ): array {
        return [
            'legalEntityId' => $id,
            'name' => $name,
            'taxRegime' => $regime,
            'taxRate' => null,
            'income' => $income,
            'expense' => $expense,
            'profit' => $profit,
            'netChange' => $netChange,
            'assets' => $assets,
        ];
    }
}
