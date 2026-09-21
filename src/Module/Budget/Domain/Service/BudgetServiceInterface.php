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

namespace App\Module\Budget\Domain\Service;

use App\Module\Budget\Domain\Entity\Budget;
use App\Module\Budget\Domain\ValueObject\BudgetUsage;
use DateTimeImmutable;

interface BudgetServiceInterface
{
    public function create(
        int $limit,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $thresholdPercent = 80,
        ?int $categoryId = null,
    ): Budget;

    public function findById(int $id): ?Budget;

    /**
     * @return list<Budget>
     */
    public function findAll(): array;

    public function update(
        int $id,
        ?int $limit = null,
        ?DateTimeImmutable $periodStart = null,
        ?DateTimeImmutable $periodEnd = null,
        ?int $thresholdPercent = null,
        ?int $categoryId = null,
        bool $replaceCategory = false,
    ): void;

    public function changeLimit(int $id, int $newLimit): void;

    /**
     * Использование бюджета в процентах (0..100+).
     */
    public function usagePercent(int $id): int;

    /**
     * Подробное использование бюджета по транзакциям за период.
     */
    public function usage(int $id): BudgetUsage;

    public function delete(int $id): void;
}