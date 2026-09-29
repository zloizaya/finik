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

namespace App\Module\Recurring\Domain\Repository;

use App\Module\Recurring\Domain\Entity\RecurringRule;
use DateTimeImmutable;

interface RecurringRuleRepositoryInterface
{
    public function findById(int $id): ?RecurringRule;

    /**
     * Все правила в стабильном порядке (id ASC).
     *
     * @return list<RecurringRule>
     */
    public function findAll(?bool $isActive = null, ?string $frequency = null): array;

    /**
     * Активные правила с autoCreate=true, подлежащие выполнению на дату $asOf
     * (next_run_at <= asOf), в порядке id ASC.
     *
     * @return list<RecurringRule>
     */
    public function findDue(DateTimeImmutable $asOf): array;

    public function save(RecurringRule $rule): void;

    public function delete(RecurringRule $rule): void;
}