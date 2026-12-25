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

#[Entity(table: 'warehouses')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Warehouse
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(500)', nullable: true)]
    private ?string $address = null;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $code = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        ?string $address = null,
        ?string $code = null,
        bool $isActive = true,
        ?int $legalEntityId = null,
    )
    {
        $this->name = self::assertName($name);
        $this->address = $address === null ? null : self::assertAddress($address);
        $this->code = $code === null ? null : self::assertCode($code);
        $this->isActive = $isActive;
        $this->legalEntityId = $legalEntityId === null ? null : self::assertLegalEntityId($legalEntityId);
        $this->createdAt = new DateTimeImmutable();
    }

    public static function assertName(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException('Warehouse name must not be empty.');
        }

        return $value;
    }

    public static function assertAddress(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException('Warehouse address must not be empty.');
        }

        return $value;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getAddress(): ?string
    {
        return $this->address;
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

    public function changeAddress(?string $address): void
    {
        $this->address = $address === null ? null : self::assertAddress($address);
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function changeCode(?string $code): void
    {
        $this->code = $code === null ? null : self::assertCode($code);
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }

    public function changeLegalEntityId(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId === null ? null : self::assertLegalEntityId($legalEntityId);
    }

    public static function assertCode(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException('Warehouse code must not be empty.');
        }

        return $value;
    }

    public static function assertLegalEntityId(int $value): int
    {
        if ($value <= 0) {
            throw new InvalidArgumentException('Legal entity id must be positive.');
        }

        return $value;
    }
}
