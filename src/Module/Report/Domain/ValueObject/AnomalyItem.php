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
 * Аномальная сумма расхода — объяснение для пользователя.
 *
 * `deviation` — отклонение в единицах σ (знаковое, `(amount − mean) / stddev`);
 * `null`, когда σ = 0 (все суммы baseline одинаковы — любое отличие от
 * среднего считается аномалией, σ-единица не определена). `mean`/`stddev` —
 * копейки (округлены в SQL), сравнение с порогом k·σ — целочисленное.
 */
final readonly class AnomalyItem
{
    /**
     * @param int          $amount      Сумма операции, копейки
     * @param int          $mean        Среднее baseline, копейки
     * @param int          $stddev      Стандартное отклонение baseline, копейки
     * @param float|null   $deviation   Отклонение в σ (округление до 2 знаков)
     * @param int          $sampleSize  Число наблюдений baseline
     * @param string       $scope       `category` | `counterparty`
     * @param string       $reason      `amount_deviation` | `frequency_burst`
     */
    public function __construct(
        public int $transactionId,
        public string $date,
        public string $scope,
        public ?int $categoryId,
        public ?string $categoryName,
        public ?int $counterpartyId,
        public ?string $counterpartyName,
        public int $amount,
        public string $currency,
        public int $mean,
        public int $stddev,
        public ?float $deviation,
        public int $sampleSize,
        public string $reason,
        public ?string $description,
    ) {
    }

    /**
     * @return array{
     *     transactionId: int,
     *     date: string,
     *     scope: string,
     *     categoryId: int|null,
     *     categoryName: string|null,
     *     counterpartyId: int|null,
     *     counterpartyName: string|null,
     *     amount: int,
     *     currency: string,
     *     mean: int,
     *     stddev: int,
     *     deviation: float|null,
     *     sampleSize: int,
     *     reason: string,
     *     description: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'transactionId' => $this->transactionId,
            'date' => $this->date,
            'scope' => $this->scope,
            'categoryId' => $this->categoryId,
            'categoryName' => $this->categoryName,
            'counterpartyId' => $this->counterpartyId,
            'counterpartyName' => $this->counterpartyName,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'mean' => $this->mean,
            'stddev' => $this->stddev,
            'deviation' => $this->deviation,
            'sampleSize' => $this->sampleSize,
            'reason' => $this->reason,
            'description' => $this->description,
        ];
    }
}
