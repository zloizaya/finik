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

namespace App\Module\Budget\Domain\ValueObject;

final readonly class BudgetUsage
{
    public function __construct(
        private int $spent,
        private int $limit,
        private int $percent,
        private int $thresholdPercent,
    ) {
    }

    public function getSpent(): int
    {
        return $this->spent;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function getPercent(): int
    {
        return $this->percent;
    }

    public function getThresholdPercent(): int
    {
        return $this->thresholdPercent;
    }

    public function isThresholdExceeded(): bool
    {
        return $this->percent >= $this->thresholdPercent;
    }
}