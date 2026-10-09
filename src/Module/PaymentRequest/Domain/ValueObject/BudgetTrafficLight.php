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

namespace App\Module\PaymentRequest\Domain\ValueObject;

use App\Shared\Domain\Money\Rounding;

/**
 * Расчёт «бюджетного светофора» для заявки на оплату.
 *
 * Все суммы — в копейках. Уровень определяется по остатку бюджета ПОСЛЕ
 * согласования заявки:
 *  - red    — остаток уходит в минус (availableAfter < 0);
 *  - green  — остаток не опускается ниже резерва (percentOf(limit, threshold));
 *  - yellow — иначе (резерв частично «съеден»).
 */
final readonly class BudgetTrafficLight
{
    public const LEVEL_GREEN = 'green';
    public const LEVEL_YELLOW = 'yellow';
    public const LEVEL_RED = 'red';

    private function __construct(
        public int $budgetAmount,
        public int $spent,
        public int $committed,
        public int $available,
        public int $requestedAmount,
        public int $availableAfter,
        public string $level,
    ) {
    }

    /**
     * @param int $budgetAmount     лимит бюджета
     * @param int $spent            фактические расходы по бюджету за период
     * @param int $committed        сумма согласованных, но не оплаченных заявок
     * @param int $requestedAmount  сумма текущей заявки
     * @param int $warningThreshold порог предупреждения (проценты, дефолт 30)
     */
    public static function calculate(
        int $budgetAmount,
        int $spent,
        int $committed,
        int $requestedAmount,
        int $warningThreshold,
    ): self {
        $available = $budgetAmount - $spent - $committed;
        $availableAfter = $available - $requestedAmount;
        $reserve = Rounding::percentOf($budgetAmount, $warningThreshold);

        $level = match (true) {
            $availableAfter < 0 => self::LEVEL_RED,
            $availableAfter >= $reserve => self::LEVEL_GREEN,
            default => self::LEVEL_YELLOW,
        };

        return new self(
            budgetAmount: $budgetAmount,
            spent: $spent,
            committed: $committed,
            available: $available,
            requestedAmount: $requestedAmount,
            availableAfter: $availableAfter,
            level: $level,
        );
    }

    /**
     * @return array{
     *     level: string,
     *     budgetAmount: int,
     *     spent: int,
     *     committed: int,
     *     available: int,
     *     requestedAmount: int,
     *     availableAfter: int,
     * }
     */
    public function toArray(): array
    {
        return [
            'level' => $this->level,
            'budgetAmount' => $this->budgetAmount,
            'spent' => $this->spent,
            'committed' => $this->committed,
            'available' => $this->available,
            'requestedAmount' => $this->requestedAmount,
            'availableAfter' => $this->availableAfter,
        ];
    }
}