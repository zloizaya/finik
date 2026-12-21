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

/**
 * Остаток товара на складе. Количество меняется только через движения.
 */
#[Entity(table: 'stocks')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Stock
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $productId;

    #[Column(type: 'bigInteger')]
    private int $warehouseId;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $quantity = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $reserve = 0;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $minStock = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $productId,
        int $warehouseId,
        int $quantity = 0,
        int $reserve = 0,
        ?int $minStock = null,
    ) {
        if ($productId <= 0) {
            throw new InvalidArgumentException('Stock product id must be positive.');
        }
        if ($warehouseId <= 0) {
            throw new InvalidArgumentException('Stock warehouse id must be positive.');
        }

        $this->productId = $productId;
        $this->warehouseId = $warehouseId;
        $this->createdAt = new DateTimeImmutable();
        $this->changeQuantity($quantity);
        $this->changeReserve($reserve);
        $this->changeMinStock($minStock);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProductId(): int
    {
        return $this->productId;
    }

    public function getWarehouseId(): int
    {
        return $this->warehouseId;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getReserve(): int
    {
        return $this->reserve;
    }

    public function getAvailable(): int
    {
        return $this->quantity - $this->reserve;
    }

    public function getMinStock(): ?int
    {
        return $this->minStock;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeQuantity(int $quantity): void
    {
        if ($quantity < 0) {
            throw new InvalidArgumentException('Stock quantity must not be negative.');
        }
        if ($this->reserve > $quantity) {
            throw new InvalidArgumentException('Stock quantity must not be less than reserve.');
        }

        $this->quantity = $quantity;
    }

    public function changeReserve(int $reserve): void
    {
        if ($reserve < 0) {
            throw new InvalidArgumentException('Stock reserve must not be negative.');
        }
        if ($reserve > $this->quantity) {
            throw new InvalidArgumentException('Stock reserve must not exceed quantity.');
        }

        $this->reserve = $reserve;
    }

    public function reserve(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Reserve quantity must be positive.');
        }
        if ($this->reserve + $quantity > $this->quantity) {
            throw new InvalidArgumentException('Not enough available stock to reserve.');
        }

        $this->reserve += $quantity;
    }

    public function unreserve(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Unreserve quantity must be positive.');
        }
        if ($quantity > $this->reserve) {
            throw new InvalidArgumentException('Cannot unreserve more than reserved quantity.');
        }

        $this->reserve -= $quantity;
    }

    public function releaseReserve(int $quantity): void
    {
        $this->reserve = max(0, $this->reserve - max(0, $quantity));
    }

    public function changeMinStock(?int $minStock): void
    {
        if ($minStock !== null && $minStock < 0) {
            throw new InvalidArgumentException('Minimum stock must not be negative.');
        }

        $this->minStock = $minStock;
    }
}
