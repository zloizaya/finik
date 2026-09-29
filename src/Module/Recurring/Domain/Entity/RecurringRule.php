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

namespace App\Module\Recurring\Domain\Entity;

use App\Module\Recurring\Domain\Enum\RecurrenceFrequency;
use App\Module\Recurring\Domain\ValueObject\TransactionTemplate;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'recurring_rules')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class RecurringRule
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    /** daily|weekly|monthly|quarterly|yearly — см. RecurrenceFrequency. */
    #[Column(type: 'string(16)')]
    private string $frequency;

    #[Column(type: 'integer', defaultValue: 1)]
    private int $interval = 1;

    /** День недели (1=Пн … 7=Вс), только для weekly. */
    #[Column(type: 'integer', nullable: true)]
    private ?int $dayOfWeek = null;

    /** День месяца (1..31), для monthly/quarterly/yearly. */
    #[Column(type: 'integer', nullable: true)]
    private ?int $dayOfMonth = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $startDate;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $endDate = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $nextRunAt;

    /** Шаблон транзакции (JSON-строка, см. TransactionTemplate). */
    #[Column(type: 'text')]
    private string $template;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $autoCreate = false;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        string $frequency,
        DateTimeImmutable $startDate,
        DateTimeImmutable $nextRunAt,
        TransactionTemplate $template,
        int $interval = 1,
        ?int $dayOfWeek = null,
        ?int $dayOfMonth = null,
        ?DateTimeImmutable $endDate = null,
        bool $autoCreate = false,
        bool $isActive = true,
    ) {
        if (!in_array($frequency, RecurrenceFrequency::values(), true)) {
            throw new InvalidArgumentException("Unknown recurrence frequency: {$frequency}.");
        }
        $this->name = $name;
        $this->frequency = $frequency;
        $this->interval = $interval;
        $this->dayOfWeek = $dayOfWeek;
        $this->dayOfMonth = $dayOfMonth;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->nextRunAt = $nextRunAt;
        $this->template = $template->toJson();
        $this->autoCreate = $autoCreate;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function getFrequency(): string
    {
        return $this->frequency;
    }

    public function getInterval(): int
    {
        return $this->interval;
    }

    public function getDayOfWeek(): ?int
    {
        return $this->dayOfWeek;
    }

    public function getDayOfMonth(): ?int
    {
        return $this->dayOfMonth;
    }

    public function getStartDate(): DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): ?DateTimeImmutable
    {
        return $this->endDate;
    }

    public function getNextRunAt(): DateTimeImmutable
    {
        return $this->nextRunAt;
    }

    public function changeFrequency(string $frequency): void
    {
        if (!in_array($frequency, RecurrenceFrequency::values(), true)) {
            throw new InvalidArgumentException("Unknown recurrence frequency: {$frequency}.");
        }
        $this->frequency = $frequency;
    }

    public function changeInterval(int $interval): void
    {
        $this->interval = $interval;
    }

    public function changeDayOfWeek(?int $dayOfWeek): void
    {
        $this->dayOfWeek = $dayOfWeek;
    }

    public function changeDayOfMonth(?int $dayOfMonth): void
    {
        $this->dayOfMonth = $dayOfMonth;
    }

    public function changeStartDate(DateTimeImmutable $startDate): void
    {
        $this->startDate = $startDate;
    }

    public function changeEndDate(?DateTimeImmutable $endDate): void
    {
        $this->endDate = $endDate;
    }

    public function moveNextRunTo(DateTimeImmutable $nextRunAt): void
    {
        $this->nextRunAt = $nextRunAt;
    }

    public function getTemplate(): TransactionTemplate
    {
        return TransactionTemplate::fromJson($this->template);
    }

    public function changeTemplate(TransactionTemplate $template): void
    {
        $this->template = $template->toJson();
    }

    public function isAutoCreate(): bool
    {
        return $this->autoCreate;
    }

    public function setAutoCreate(bool $autoCreate): void
    {
        $this->autoCreate = $autoCreate;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }
}