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

use App\Module\Category\Domain\Entity\Category;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'budget')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Budget
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Лимит в копейках. */
    #[Column(type: 'bigInteger')]
    private int $limit;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $periodStart;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $periodEnd;

    /** Порог оповещения, в процентах от лимита. */
    #[Column(type: 'integer')]
    private int $thresholdPercent;

    /** Плановый лимит по месяцам в копейках (nullable — план не задан). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $planAmount = null;

    /** Справочный id проекта (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    /** Подразделение (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $departmentId = null;

    #[RefersTo(target: Category::class, nullable: true, innerKey: 'category_id', fkAction: 'SET NULL')]
    private ?Category $category = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        int $limit,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $thresholdPercent = 80,
        ?Category $category = null,
        ?int $projectId = null,
    ) {
        if ($periodStart >= $periodEnd) {
            throw new \InvalidArgumentException('Period start must be less than period end');
        }

        $this->limit = $limit;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->thresholdPercent = $thresholdPercent;
        $this->category = $category;
        $this->projectId = $projectId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlanAmount(): ?int
    {
        return $this->planAmount;
    }

    public function changePlanAmount(?int $planAmount): void
    {
        $this->planAmount = $planAmount;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function changeLimit(int $limit): void
    {
        $this->limit = $limit;
    }

    public function changePeriod(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): void
    {
        if ($periodStart >= $periodEnd) {
            throw new \InvalidArgumentException('Period start must be less than period end');
        }

        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
    }

    public function changeThresholdPercent(int $thresholdPercent): void
    {
        $this->thresholdPercent = $thresholdPercent;
    }

    public function changeCategory(?Category $category): void
    {
        $this->category = $category;
    }

    public function getPeriodStart(): DateTimeImmutable
    {
        return $this->periodStart;
    }

    public function getPeriodEnd(): DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function getThresholdPercent(): int
    {
        return $this->thresholdPercent;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function markDeleted(): void
    {
        $this->deletedAt = new DateTimeImmutable();
    }

    public function restore(): void
    {
        $this->deletedAt = null;
    }
    public function getDepartmentId(): ?int
    {
        return $this->departmentId;
    }

    public function changeDepartment(?int $departmentId): void
    {
        $this->departmentId = $departmentId;
    }

}