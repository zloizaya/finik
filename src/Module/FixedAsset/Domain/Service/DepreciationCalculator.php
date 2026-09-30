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

namespace App\Module\FixedAsset\Domain\Service;

use App\Module\FixedAsset\Domain\Entity\FixedAsset;
use DateTimeImmutable;

/**
 * Расчёт амортизации основного средства.
 *
 * Начисление идёт по календарным месяцам, начиная с месяца постановки на учёт.
 * Частичные месяцы не применяются: неполный месяц амортизируется целиком —
 * это управленческий, а не бухгалтерский учёт.
 *
 * - `linear` — равномерно: (первоначальная − остаточная) / срок;
 * - `reducing_balance` — от остатка: остаток × 2 / срок.
 *
 * Сумма месяца всегда ограничена остаточной стоимостью: балансовая стоимость
 * не опускается ниже остатка.
 */
final class DepreciationCalculator
{
    /** Метод амортизации по умолчанию. */
    public const DEFAULT_METHOD = 'linear';

    /**
     * Сумма амортизации за месяц по текущему состоянию актива, в копейках.
     */
    public function monthlyAmount(FixedAsset $asset): int
    {
        return $this->amountForAccumulated($asset, $asset->getAccumulatedDepreciation());
    }

    /**
     * Плановые начисления за период: первый месяц берётся от даты постановки,
     * суммы считаются помесячно до `$asOf` включительно.
     *
     * @return list<array{periodStart: string, periodEnd: string, amount: int}>
     */
    public function monthlySchedule(FixedAsset $asset, DateTimeImmutable $asOf): array
    {
        if ($asset->isDisposed()) {
            return [];
        }

        $disposedAt = $asset->getDisposedAt();
        if ($disposedAt !== null && $disposedAt < $asOf) {
            $asOf = $disposedAt;
        }

        $cursor = new DateTimeImmutable($asset->getAcquiredAt()->format('Y-m-01'));
        $end = new DateTimeImmutable($asOf->format('Y-m-01'));

        $schedule = [];
        $accrued = $asset->getAccumulatedDepreciation();
        $remaining = $asset->getInitialCost() - $asset->getResidualValue() - $accrued;

        while ($cursor <= $end && $remaining > 0) {
            $monthly = $this->amountForAccumulated($asset, $accrued);

            if ($monthly <= 0) {
                break;
            }

            $monthly = min($monthly, $remaining);
            $accrued += $monthly;
            $remaining -= $monthly;

            $schedule[] = [
                'periodStart' => $cursor->format('Y-m-d'),
                'periodEnd' => $cursor->format('Y-m-t'),
                'amount' => $monthly,
            ];

            $cursor = $cursor->modify('+1 month');
        }

        return $schedule;
    }

    /**
     * Сумма месяца при заданной накопленной амортизации — внутренний счётчик
     * планировщика, не трогающий состояние сущности.
     */
    private function amountForAccumulated(FixedAsset $asset, int $accumulated): int
    {
        $depreciable = $asset->getInitialCost() - $asset->getResidualValue();
        $months = $asset->getUsefulLifeMonths();

        if ($depreciable <= 0 || $months <= 0) {
            return 0;
        }

        $remaining = $depreciable - $accumulated;

        if ($remaining <= 0) {
            return 0;
        }

        if ($asset->getDepreciationMethod() === 'reducing_balance') {
            $bookValue = max($asset->getResidualValue(), $asset->getInitialCost() - $accumulated);
            $amount = (int) ($bookValue * 2 / $months);
        } else {
            $amount = (int) ($depreciable / $months);
        }

        return max(0, min($amount, $remaining));
    }
}
