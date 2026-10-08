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

namespace App\Module\Project\Domain\ValueObject;

/**
 * План-факт проекта за период (суммы в копейках).
 *
 * @phpstan-type CategoryRow array{categoryId: int|null, categoryName: string, type: string, plan: int, actual: int, variance: int}
 * @phpstan-type OutOfPlanRow array{id: int, date: string, amount: int, categoryId: int|null, categoryName: string|null, description: string|null}
 */
final readonly class ProjectPlanVsFact
{
    /**
     * @param list<CategoryRow> $byCategory
     * @param list<OutOfPlanRow> $outOfPlan
     */
    public function __construct(
        public string $from,
        public string $to,
        public int $plan,
        public int $income,
        public int $expense,
        public int $margin,
        public ?int $marginPercent,
        public int $variance,
        public int $outOfPlanAmount,
        public int $outOfPlanCount,
        public array $byCategory,
        public array $outOfPlan,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'plan' => $this->plan,
            'income' => $this->income,
            'expense' => $this->expense,
            'margin' => $this->margin,
            'marginPercent' => $this->marginPercent,
            'variance' => $this->variance,
            'outOfPlanAmount' => $this->outOfPlanAmount,
            'outOfPlanCount' => $this->outOfPlanCount,
            'byCategory' => $this->byCategory,
            'outOfPlan' => $this->outOfPlan,
        ];
    }
}
