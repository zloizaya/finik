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

namespace App\Module\PaymentRequest\Domain\Entity;

use App\Shared\Domain\Json\JsonCodec;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Шаблон маршрута согласования.
 *
 * Условие (`condition`) и шаги (`steps`) хранятся JSON-строками в тестовых
 * колонках (Cycle не поддерживает jsonb нативно — паттерн `Notification::$payload`).
 *
 * Формат condition (все ключи опциональны, совпадение = AND):
 *   ["amount":{"from":100000,"to":500000}, "projectId":3]
 * Формат steps:
 *   [{"order":1,"role":"manager","mode":"all"},
 *    {"order":2,"userId":5,"mode":"any"}]
 */
#[Entity(table: 'approval_routes')]
#[Index(['is_active'], name: 'approval_routes_index_is_active')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class ApprovalRoute
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 128)]
    private string $name;

    #[Column(type: 'text', nullable: true)]
    private ?string $condition = null;

    #[Column(type: 'text')]
    private string $steps;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(string $name, array $condition, array $steps)
    {
        if ($steps === []) {
            throw new \InvalidArgumentException('Route must have at least one step');
        }

        $this->name = $name;
        $this->condition = $condition === [] ? null : JsonCodec::encode($condition);
        $this->steps = JsonCodec::encode($steps);
        $this->isActive = true;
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

    public function getCondition(): array
    {
        return $this->condition === null ? [] : JsonCodec::decode($this->condition);
    }

    public function getSteps(): array
    {
        return JsonCodec::decode($this->steps);
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function changeCondition(array $condition): void
    {
        $this->condition = $condition === [] ? null : JsonCodec::encode($condition);
    }

    public function changeSteps(array $steps): void
    {
        if ($steps === []) {
            throw new \InvalidArgumentException('Route must have at least one step');
        }
        $this->steps = JsonCodec::encode($steps);
    }

    public function setActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }
}