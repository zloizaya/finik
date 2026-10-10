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

use App\Module\Report\Domain\Enum\ForecastRiskLevel;

/**
 * Строка прогноза: остаток и движение одного дня.
 */
final readonly class ForecastDay
{
    public function __construct(
        public string $date,
        public int $openingBalance,
        public int $inflow,
        public int $outflow,
        public int $closingBalance,
        public ForecastRiskLevel $riskLevel,
    ) {
    }

    /**
     * @return array{
     *     date: string,
     *     openingBalance: int,
     *     inflow: int,
     *     outflow: int,
     *     closingBalance: int,
     *     riskLevel: string
     * }
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'openingBalance' => $this->openingBalance,
            'inflow' => $this->inflow,
            'outflow' => $this->outflow,
            'closingBalance' => $this->closingBalance,
            'riskLevel' => $this->riskLevel->value,
        ];
    }
}
