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

namespace App\Module\Inventory\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Папка (группа) товаров.
 */
#[Entity(table: 'product_folders')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class ProductFolder
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'integer', nullable: true)]
    private ?int $parentId = null;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $externalId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(string $name, ?int $parentId = null, ?string $externalId = null)
    {
        $this->name = self::assertName($name);
        $this->changeParentId($parentId);
        $this->changeExternalId($externalId);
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

    public function getParentId(): ?int
    {
        return $this->parentId;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeName(string $name): void
    {
        $this->name = self::assertName($name);
    }

    public function changeParentId(?int $parentId): void
    {
        if ($parentId !== null && $parentId <= 0) {
            throw new InvalidArgumentException('Parent folder ID must be positive.');
        }
        if ($parentId !== null && $parentId === $this->id) {
            throw new InvalidArgumentException('Folder cannot be its own parent.');
        }
        $this->parentId = $parentId;
    }

    public function changeExternalId(?string $externalId): void
    {
        $externalId = $externalId !== null ? trim($externalId) : null;
        $this->externalId = $externalId === '' ? null : $externalId;
    }

    public static function assertName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Folder name must not be empty.');
        }

        return $name;
    }
}
