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

namespace App\Module\Payroll\Domain\Service;

use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function array_values;
use function in_array;
use function ksort;
use function number_format;
use function sprintf;
use function str_pad;
use function usort;

use const STR_PAD_LEFT;

/**
 * Агрегация унифицированного налогового регистра в форматы 6-НДФЛ и 2-НДФЛ.
 * Чистое преобразование нормализованных строк (без БД и внешних отправок).
 */
final class NdflReportCalculator
{
    /**
     * @param list<array<string, mixed>> $entries
     * @return array<string, mixed>
     */
    public function build6Ndfl(array $entries, int $year, int $quarter): array
    {
        if ($year < 2000 || $year > 2200) {
            throw new InvalidArgumentException('year must be between 2000 and 2200.');
        }
        if ($quarter < 1 || $quarter > 4) {
            throw new InvalidArgumentException('quarter must be between 1 and 4.');
        }

        $yearStart = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $yearEnd = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        $quarterStartMonth = ($quarter - 1) * 3 + 1;
        $quarterStart = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $quarterStartMonth));
        $quarterEnd = (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $quarterStartMonth)))
            ->modify('+2 months')
            ->modify('last day of this month');

        $warnings = [];
        $section1 = [];
        $section2 = [];
        $rows = [];
        $totals = [
            'incomeKopecks' => 0,
            'deductionKopecks' => 0,
            'taxableBaseKopecks' => 0,
            'taxAssessedKopecks' => 0,
            'taxWithheldKopecks' => 0,
        ];

        foreach ($entries as $entry) {
            if (($entry['sourceStatus'] ?? '') === 'cancelled') {
                continue;
            }
            $incomeDate = self::dateOrNull($entry['incomeDate'] ?? null);
            if ($incomeDate === null) {
                $warnings[] = 'entry_missing_income_date';
                continue;
            }
            if ($incomeDate < $yearStart || $incomeDate > $yearEnd) {
                continue;
            }
            $paymentDate = self::dateOrNull($entry['paymentDate'] ?? null);
            $rateBps = isset($entry['rateBps']) && is_int($entry['rateBps']) ? $entry['rateBps'] : 1300;
            $income = self::intValue($entry['amountKopecks'] ?? 0);
            $deduction = self::intValue($entry['deductionKopecks'] ?? 0);
            $base = self::intValue($entry['taxableBaseKopecks'] ?? 0);
            $assessed = self::intValue($entry['taxAssessedKopecks'] ?? 0);
            $withheld = self::intValue($entry['taxWithheldKopecks'] ?? 0);
            $incomeCode = (string) ($entry['incomeCode'] ?? '2000');
            $sourceType = (string) ($entry['sourceType'] ?? '');
            $sourceId = (int) ($entry['sourceId'] ?? 0);
            $employeeId = (int) ($entry['employeeId'] ?? 0);
            $legacy = (bool) ($entry['legacy'] ?? false);
            if ($legacy) {
                $warnings[] = sprintf('legacy_payroll_payment_derived:%s:%d', $sourceType, $sourceId);
            }

            if ($incomeDate > $quarterEnd) {
                continue;
            }

            if (!isset($section1[$rateBps])) {
                $section1[$rateBps] = [
                    'rateBps' => $rateBps,
                    'rateLabel' => self::rateLabel($rateBps),
                    'line020' => 0,
                    'line030' => 0,
                    'line040' => 0,
                    'line060' => 0,
                    'line070' => 0,
                    'taxableBaseKopecks' => 0,
                ];
            }
            $section1[$rateBps]['line020'] += $income;
            $section1[$rateBps]['line030'] += $deduction;
            $section1[$rateBps]['line040'] += $assessed;
            $section1[$rateBps]['line060'] += $assessed;
            $section1[$rateBps]['line070'] += $withheld;
            $section1[$rateBps]['taxableBaseKopecks'] += $base;
            $totals['incomeKopecks'] += $income;
            $totals['deductionKopecks'] += $deduction;
            $totals['taxableBaseKopecks'] += $base;
            $totals['taxAssessedKopecks'] += $assessed;
            $totals['taxWithheldKopecks'] += $withheld;

            $rows[] = [
                'sourceType' => $sourceType,
                'sourceId' => $sourceId,
                'employeeId' => $employeeId,
                'employeeName' => $entry['employeeName'] ?? null,
                'period' => $entry['period'] ?? null,
                'incomeDate' => $incomeDate->format('Y-m-d'),
                'paymentDate' => $paymentDate?->format('Y-m-d'),
                'incomeCode' => $incomeCode,
                'amountKopecks' => $income,
                'deductionKopecks' => $deduction,
                'taxableBaseKopecks' => $base,
                'taxAssessedKopecks' => $assessed,
                'taxWithheldKopecks' => $withheld,
                'rateBps' => $rateBps,
                'legacy' => $legacy,
                'sourceStatus' => $entry['sourceStatus'] ?? null,
            ];

            if ($paymentDate === null) {
                if ($incomeDate >= $quarterStart && $incomeDate <= $quarterEnd) {
                    $warnings[] = sprintf('entry_payment_date_missing:%s:%d', $sourceType, $sourceId);
                }
                continue;
            }
            if ($paymentDate < $quarterStart || $paymentDate > $quarterEnd) {
                continue;
            }
            $groupKey = $incomeCode . '|' . $incomeDate->format('Y-m-d') . '|' . $paymentDate->format('Y-m-d');
            $deadline = $paymentDate->modify('+1 day');
            if (!isset($section2[$groupKey])) {
                $section2[$groupKey] = [
                    'incomeCode' => $incomeCode,
                    'dateOfReceipt' => $incomeDate->format('Y-m-d'),
                    'dateOfWithholding' => $paymentDate->format('Y-m-d'),
                    'paymentDate' => $paymentDate->format('Y-m-d'),
                    'deadlineDate' => $deadline->format('Y-m-d'),
                    'amountKopecks' => 0,
                    'taxWithheldKopecks' => 0,
                    'count' => 0,
                ];
            }
            $section2[$groupKey]['amountKopecks'] += $income;
            $section2[$groupKey]['taxWithheldKopecks'] += $withheld;
            $section2[$groupKey]['count']++;
        }

        ksort($section1);
        usort($section2, static function (array $a, array $b): int {
            return [$a['paymentDate'], $a['incomeCode'], $a['dateOfReceipt']]
                <=> [$b['paymentDate'], $b['incomeCode'], $b['dateOfReceipt']];
        });

        return [
            'year' => $year,
            'quarter' => $quarter,
            'periodStart' => $yearStart->format('Y-m-d'),
            'periodEnd' => $quarterEnd->format('Y-m-d'),
            'quarterStart' => $quarterStart->format('Y-m-d'),
            'quarterEnd' => $quarterEnd->format('Y-m-d'),
            'generatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
            'section1' => array_values($section1),
            'section2' => $section2,
            'totals' => $totals,
            'entries' => $rows,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return array<int, array<string, mixed>> employeeId => aggregated data
     */
    public function build2Ndfl(array $entries, int $year): array
    {
        if ($year < 2000 || $year > 2200) {
            throw new InvalidArgumentException('year must be between 2000 and 2200.');
        }
        $yearStart = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $yearEnd = new DateTimeImmutable(sprintf('%04d-12-31', $year));

        /** @var array<int, array{employeeId: int, employeeName: string, incomeCodes: array<string, array{incomeCode: string, amountKopecks: int, deductionKopecks: int, taxableBaseKopecks: int, taxAssessedKopecks: int, taxWithheldKopecks: int, entriesCount: int}>, totalIncomeKopecks: int, totalDeductionKopecks: int, totalTaxableBaseKopecks: int, totalTaxAssessedKopecks: int, totalTaxWithheldKopecks: int, entriesCount: int, warnings: list<string>}> $result */
        $result = [];
        foreach ($entries as $entry) {
            if (($entry['sourceStatus'] ?? '') === 'cancelled') {
                continue;
            }
            $incomeDate = self::dateOrNull($entry['incomeDate'] ?? null);
            if ($incomeDate === null || $incomeDate < $yearStart || $incomeDate > $yearEnd) {
                continue;
            }
            $employeeId = self::intValue($entry['employeeId'] ?? 0);
            if ($employeeId < 1) {
                continue;
            }
            $incomeCodeRaw = $entry['incomeCode'] ?? null;
            $incomeCode = is_string($incomeCodeRaw) ? $incomeCodeRaw : '2000';
            if (!isset($result[$employeeId])) {
                $result[$employeeId] = [
                    'employeeId' => $employeeId,
                    'employeeName' => is_string($entry['employeeName'] ?? null) ? $entry['employeeName'] : '',
                    'incomeCodes' => [],
                    'totalIncomeKopecks' => 0,
                    'totalDeductionKopecks' => 0,
                    'totalTaxableBaseKopecks' => 0,
                    'totalTaxAssessedKopecks' => 0,
                    'totalTaxWithheldKopecks' => 0,
                    'entriesCount' => 0,
                    'warnings' => [],
                ];
            }
            $row = $result[$employeeId];
            $income = self::intValue($entry['amountKopecks'] ?? 0);
            $deduction = self::intValue($entry['deductionKopecks'] ?? 0);
            $base = self::intValue($entry['taxableBaseKopecks'] ?? 0);
            $assessed = self::intValue($entry['taxAssessedKopecks'] ?? 0);
            $withheld = self::intValue($entry['taxWithheldKopecks'] ?? 0);
            $codeRow = $row['incomeCodes'][$incomeCode] ?? [
                'incomeCode' => $incomeCode,
                'amountKopecks' => 0,
                'deductionKopecks' => 0,
                'taxableBaseKopecks' => 0,
                'taxAssessedKopecks' => 0,
                'taxWithheldKopecks' => 0,
                'entriesCount' => 0,
            ];
            $codeRow['amountKopecks'] += $income;
            $codeRow['deductionKopecks'] += $deduction;
            $codeRow['taxableBaseKopecks'] += $base;
            $codeRow['taxAssessedKopecks'] += $assessed;
            $codeRow['taxWithheldKopecks'] += $withheld;
            $codeRow['entriesCount']++;
            $row['incomeCodes'][$incomeCode] = $codeRow;

            $row['totalIncomeKopecks'] += $income;
            $row['totalDeductionKopecks'] += $deduction;
            $row['totalTaxableBaseKopecks'] += $base;
            $row['totalTaxAssessedKopecks'] += $assessed;
            $row['totalTaxWithheldKopecks'] += $withheld;
            $row['entriesCount']++;
            if (($entry['legacy'] ?? false) === true) {
                $sourceType = $entry['sourceType'] ?? null;
                $warning = sprintf(
                    'legacy_payroll_payment_derived:%s:%d',
                    is_string($sourceType) ? $sourceType : '',
                    self::intValue($entry['sourceId'] ?? 0),
                );
                if (!in_array($warning, $row['warnings'], true)) {
                    $row['warnings'][] = $warning;
                }
            }
            $result[$employeeId] = $row;
        }

        $output = [];
        foreach ($result as $employeeId => $row) {
            ksort($row['incomeCodes']);
            $row['incomeCodes'] = array_values($row['incomeCodes']);
            $output[$employeeId] = $row;
        }
        ksort($output);

        return $output;
    }

    private static function dateOrNull(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date === false ? null : $date;
    }

    private static function intValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return 0;
    }

    private static function rateLabel(int $rateBps): string
    {
        $whole = intdiv($rateBps, 100);
        $fraction = $rateBps % 100;
        if ($fraction === 0) {
            return $whole . '%';
        }

        return $whole . ',' . str_pad((string) $fraction, 2, '0', STR_PAD_LEFT) . '%';
    }
}
