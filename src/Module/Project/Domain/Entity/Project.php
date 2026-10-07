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

namespace App\Module\Project\Domain\Entity;

use App\Module\Project\Domain\Enum\ProjectStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'projects')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Project
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $code = null;

    #[Column(type: 'string(20)', defaultValue: ProjectStatus::ACTIVE->value)]
    private string $status = ProjectStatus::ACTIVE->value;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $startsAt = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $endsAt = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $budgetAmount = null;

    #[Column(type: 'string(3)', defaultValue: 'RUB')]
    private string $currency = 'RUB';

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $customerId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $responsibleUserId = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $name,
        ?string $code = null,
        string $status = ProjectStatus::ACTIVE->value,
        ?DateTimeImmutable $startsAt = null,
        ?DateTimeImmutable $endsAt = null,
        ?int $budgetAmount = null,
        string $currency = 'RUB',
        ?int $customerId = null,
        ?int $responsibleUserId = null,
        ?string $description = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Project name must not be empty.');
        }
        if ($startsAt !== null && $endsAt !== null && $startsAt > $endsAt) {
            throw new InvalidArgumentException('Project startsAt must be less than or equal to endsAt.');
        }
        if ($budgetAmount !== null && $budgetAmount <= 0) {
            throw new InvalidArgumentException('Project budgetAmount must be positive.');
        }

        $this->name = trim($name);
        $this->code = $code === null || trim($code) === '' ? null : trim($code);
        $this->status = $status;
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
        $this->budgetAmount = $budgetAmount;
        $this->currency = $currency;
        $this->customerId = $customerId;
        $this->responsibleUserId = $responsibleUserId;
        $this->description = $description === null || trim($description) === '' ? null : trim($description);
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

    public function changeName(string $name): void
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Project name must not be empty.');
        }

        $this->name = trim($name);
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function changeCode(?string $code): void
    {
        $this->code = $code === null || trim($code) === '' ? null : trim($code);
    }

    public function getStatus(): ProjectStatus
    {
        return ProjectStatus::from($this->status);
    }

    public function getStatusValue(): string
    {
        return $this->status;
    }

    public function setStatus(ProjectStatus $status): void
    {
        $this->status = $status->value;
    }

    public function getStartsAt(): ?DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): ?DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function changePeriod(?DateTimeImmutable $startsAt, ?DateTimeImmutable $endsAt): void
    {
        if ($startsAt !== null && $endsAt !== null && $startsAt > $endsAt) {
            throw new InvalidArgumentException('Project startsAt must be less than or equal to endsAt.');
        }

        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
    }

    public function getBudgetAmount(): ?int
    {
        return $this->budgetAmount;
    }

    public function changeBudgetAmount(?int $budgetAmount): void
    {
        if ($budgetAmount !== null && $budgetAmount <= 0) {
            throw new InvalidArgumentException('Project budgetAmount must be positive.');
        }

        $this->budgetAmount = $budgetAmount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function changeCurrency(string $currency): void
    {
        if (strlen($currency) !== 3) {
            throw new InvalidArgumentException('Currency must be a 3-letter code.');
        }

        $this->currency = strtoupper($currency);
    }

    public function getCustomerId(): ?int
    {
        return $this->customerId;
    }

    public function changeCustomer(?int $customerId): void
    {
        $this->customerId = $customerId;
    }

    public function getResponsibleUserId(): ?int
    {
        return $this->responsibleUserId;
    }

    public function changeResponsible(?int $responsibleUserId): void
    {
        $this->responsibleUserId = $responsibleUserId;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description === null || trim($description) === '' ? null : trim($description);
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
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
}
