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

namespace App\Module\Category\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'category')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Category
{
    /**
     * Тип категории «Дивиденды» (этап P4): формально не income/expense, но
     * операции по ней проводятся как expense — см. тип специальный, а не
     * вложенный узел дерева расходов, чтобы агрегаты находили их по типу.
     */
    public const TYPE_DIVIDEND = 'dividend';

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(16)')]
    private string $type;

    #[RefersTo(target: self::class, nullable: true, innerKey: 'parent_id')]
    private ?Category $parent = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(string $name, string $type, ?Category $parent = null)
    {
        $this->name = $name;
        $this->type = $type;
        $this->parent = $parent;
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

    public function getType(): string
    {
        return $this->type;
    }

    public function getParent(): ?Category
    {
        return $this->parent;
    }

    public function moveTo(?Category $parent): void
    {
        if ($parent !== null && $parent->getId() === $this->id) {
            throw new \InvalidArgumentException('Category cannot be a parent of itself');
        }

        $this->parent = $parent;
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