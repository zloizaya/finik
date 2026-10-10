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
 * Всплеск частоты расходов: за день группа получила операций больше,
 * чем `meanCount + k·σ_count` по дневным счётчикам baseline.
 *
 * Частота считается без привязки к валюте (это поведение, а не сумма);
 * `sampleSize` — число дней окна baseline (90).
 */
final readonly class FrequencyAnomaly
{
    /**
     * @param int    $count      Операций группы за день
     * @param float  $meanCount  Среднее число операций в день по baseline
     * @param float  $stddevCount σ дневных счётчиков baseline
     * @param int    $sampleSize Число дней baseline
     * @param string $scope      `category` | `counterparty`
     * @param string $reason     Всегда `frequency_burst`
     */
    public function __construct(
        public string $date,
        public string $scope,
        public int $groupId,
        public ?string $groupName,
        public int $count,
        public float $meanCount,
        public float $stddevCount,
        public int $sampleSize,
        public string $reason,
    ) {
    }

    /**
     * @return array{
     *     date: string,
     *     scope: string,
     *     groupId: int,
     *     groupName: string|null,
     *     count: int,
     *     meanCount: float,
     *     stddevCount: float,
     *     sampleSize: int,
     *     reason: string
     * }
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'scope' => $this->scope,
            'groupId' => $this->groupId,
            'groupName' => $this->groupName,
            'count' => $this->count,
            'meanCount' => $this->meanCount,
            'stddevCount' => $this->stddevCount,
            'sampleSize' => $this->sampleSize,
            'reason' => $this->reason,
        ];
    }
}
