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

use App\Module\Payroll\Domain\ValueObject\EnforcementCalculationResult;
use App\Module\Payroll\Domain\ValueObject\EnforcementDocumentInfo;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Shared\Domain\Money\Rounding;
use InvalidArgumentException;

use function array_values;
use function count;
use function intdiv;
use function max;
use function min;
use function usort;

/**
 * Расчёт удержаний по исполнительным документам из post-NDFL базы:
 * процент/фиксированная сумма + накопленный долг, общий предел 50 % (70 % при
 * наличии долга) из политики, приоритеты и пропорциональная разбивка внутри
 * одного приоритета, перенос остатка в долг (arrears).
 */
final class EnforcementCalculator
{
    private const BASIS_POINTS = 10000;

    /**
     * @param list<EnforcementDocumentInfo> $documents
     * @param array<int, int> $arrearsBeforeByDocumentId
     */
    public function calculate(
        int $baseAmount,
        array $documents,
        array $arrearsBeforeByDocumentId,
        PayrollPolicyConfig $config,
    ): EnforcementCalculationResult {
        $base = max(0, $baseAmount);
        if ($base === 0 || $documents === []) {
            return new EnforcementCalculationResult(0, $base, $config->enforcementMaxWithholdingBps, 0, []);
        }

        $hasArrears = false;
        foreach ($documents as $document) {
            if (($arrearsBeforeByDocumentId[$document->id] ?? 0) > 0) {
                $hasArrears = true;
                break;
            }
        }
        $capBps = $hasArrears
            ? $config->enforcementMaxWithholdingArrearsBps
            : $config->enforcementMaxWithholdingBps;
        $totalCap = Rounding::halfUp($base * $capBps, self::BASIS_POINTS);

        $sorted = $documents;
        usort($sorted, static function (EnforcementDocumentInfo $a, EnforcementDocumentInfo $b): int {
            return $a->priority <=> $b->priority ?: $a->id <=> $b->id;
        });

        $warnings = [];
        /** @var array<int, array<string, mixed>> $planned */
        $planned = [];
        foreach ($sorted as $document) {
            $arrearsBefore = max(0, $arrearsBeforeByDocumentId[$document->id] ?? 0);
            $due = 0;
            if ($document->percentBps !== null && $document->percentBps > 0) {
                $due = Rounding::halfUp($base * $document->percentBps, self::BASIS_POINTS);
            } elseif ($document->fixedAmountKopecks !== null) {
                $due = max(0, $document->fixedAmountKopecks);
            }
            $claimed = $due + $arrearsBefore;
            $documentCapBps = $document->maxWithholdingBps ?? $capBps;
            $documentCapBps = min($documentCapBps, $capBps);
            $documentCap = Rounding::halfUp($base * $documentCapBps, self::BASIS_POINTS);
            $allocatable = min($claimed, $documentCap);
            $planned[] = [
                'documentId' => $document->id,
                'kind' => $document->kind,
                'priority' => $document->priority,
                'capBps' => $documentCapBps,
                'capAmount' => $documentCap,
                'baseAmount' => $base,
                'dueAmount' => $due,
                'arrearsBefore' => $arrearsBefore,
                'claimedAmount' => $claimed,
                'allocatableAmount' => $allocatable,
                'withheldAmount' => 0,
            ];
        }

        $remainingCap = $totalCap;
        $index = 0;
        $plannedCount = count($planned);
        while ($index < $plannedCount && $remainingCap > 0) {
            $priority = $planned[$index]['priority'];
            $group = [];
            while ($index < $plannedCount && $planned[$index]['priority'] === $priority) {
                $group[] = $index;
                $index++;
            }
            $groupClaims = 0;
            foreach ($group as $groupIndex) {
                $groupClaims += (int) $planned[$groupIndex]['allocatableAmount'];
            }
            if ($groupClaims <= 0) {
                continue;
            }
            if ($groupClaims <= $remainingCap) {
                foreach ($group as $groupIndex) {
                    $withheld = (int) $planned[$groupIndex]['allocatableAmount'];
                    $planned[$groupIndex]['withheldAmount'] = $withheld;
                    $remainingCap -= $withheld;
                }
                continue;
            }

            // Пропорциональная разбивка внутри приоритета с распределением остатка.
            $assigned = 0;
            foreach ($group as $groupIndex) {
                $weight = (int) $planned[$groupIndex]['allocatableAmount'];
                $share = Rounding::halfUp($remainingCap * $weight, $groupClaims);
                $planned[$groupIndex]['withheldAmount'] = $share;
                $assigned += $share;
            }
            $diff = $remainingCap - $assigned;
            if ($diff !== 0) {
                // Остаток от округления — самому крупному требованию в группе.
                $largestIndex = $group[0];
                $largestWeight = -1;
                foreach ($group as $groupIndex) {
                    $weight = (int) $planned[$groupIndex]['allocatableAmount'];
                    if ($weight > $largestWeight) {
                        $largestWeight = $weight;
                        $largestIndex = $groupIndex;
                    }
                }
                $planned[$largestIndex]['withheldAmount'] = max(
                    0,
                    min(
                        (int) $planned[$largestIndex]['allocatableAmount'],
                        (int) $planned[$largestIndex]['withheldAmount'] + $diff,
                    ),
                );
            }
            $remainingCap = 0;
            $warnings[] = 'enforcement_cap_applied';
        }

        $totalDeduction = 0;
        $items = [];
        foreach ($planned as $row) {
            $withheld = min(
                max(0, (int) $row['withheldAmount']),
                (int) $row['allocatableAmount'],
            );
            $claimed = (int) $row['claimedAmount'];
            $arrearsAfter = max(0, $claimed - $withheld);
            $totalDeduction += $withheld;
            $items[] = [
                'documentId' => (int) $row['documentId'],
                'kind' => (string) $row['kind'],
                'priority' => (int) $row['priority'],
                'capBps' => (int) $row['capBps'],
                'capAmount' => (int) $row['capAmount'],
                'baseAmount' => $base,
                'dueAmount' => (int) $row['dueAmount'],
                'claimedAmount' => $claimed,
                'withheldAmount' => $withheld,
                'arrearsBefore' => (int) $row['arrearsBefore'],
                'arrearsAfter' => $arrearsAfter,
            ];
        }

        return new EnforcementCalculationResult(
            $totalDeduction,
            $base,
            $capBps,
            $totalCap,
            $items,
            array_values(array_unique($warnings)),
        );
    }
}
