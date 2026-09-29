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

namespace App\Module\Budget\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'budget_plans')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class BudgetPlan
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $budgetId;

    #[Column(type: 'date')]
    private DateTimeImmutable $periodStart;

    #[Column(type: 'date')]
    private DateTimeImmutable $periodEnd;

    /** Планируемая сумма за период в копейках. */
    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $budgetId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $amount,
    ) {
        if ($periodStart > $periodEnd) {
            throw new \InvalidArgumentException('Period start must be less than or equal to period end');
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Plan amount must be positive');
        }

        $this->budgetId = $budgetId;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->amount = $amount;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBudgetId(): int
    {
        return $this->budgetId;
    }

    public function getPeriodStart(): DateTimeImmutable
    {
        return $this->periodStart;
    }

    public function getPeriodEnd(): DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function changePeriod(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): void
    {
        if ($periodStart > $periodEnd) {
            throw new \InvalidArgumentException('Period start must be less than or equal to period end');
        }

        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
    }

    public function changeAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Plan amount must be positive');
        }

        $this->amount = $amount;
    }
}