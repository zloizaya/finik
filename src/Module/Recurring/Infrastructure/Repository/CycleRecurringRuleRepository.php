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

namespace App\Module\Recurring\Infrastructure\Repository;

use App\Module\Recurring\Domain\Entity\RecurringRule;
use App\Module\Recurring\Domain\Repository\RecurringRuleRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

/**
 * @extends AbstractCycleRepository<RecurringRule>
 */
final class CycleRecurringRuleRepository extends AbstractCycleRepository implements RecurringRuleRepositoryInterface
{
    protected function entityClass(): string
    {
        return RecurringRule::class;
    }

    public function findById(int $id): ?RecurringRule
    {
        /** @var RecurringRule|null $rule */
        $rule = $this->repository()
            ->findOne(['id' => $id]);

        return $rule;
    }

    public function findAll(?bool $isActive = null, ?string $frequency = null): array
    {
        $query = $this->repository()->select();

        if ($isActive !== null) {
            $query = $query->where('is_active', $isActive);
        }
        if ($frequency !== null) {
            $query = $query->where('frequency', $frequency);
        }

        /** @var Select $query */
        $query = $query->orderBy('id', 'ASC');

        /** @var list<RecurringRule> $result */
        $result = iterator_to_array($query->getIterator(), false);

        return $result;
    }

    public function findDue(DateTimeImmutable $asOf): array
    {
        /** @var Select $query */
        $query = $this->repository()
            ->select()
            ->where('is_active', true)
            ->where('auto_create', true)
            ->where('next_run_at', '<=', $asOf->format('Y-m-d'))
            ->orderBy('id', 'ASC');

        /** @var list<RecurringRule> $result */
        $result = iterator_to_array($query->getIterator(), false);

        return $result;
    }

    public function save(RecurringRule $rule): void
    {
        $this->persist($rule);
    }

    public function delete(RecurringRule $rule): void
    {
        $this->deleteEntity($rule);
    }
}