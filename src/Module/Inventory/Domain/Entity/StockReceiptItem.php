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

use App\Shared\Domain\Money\Rounding;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Позиция приёмки со снапшотами товара на момент создания.
 */
#[Entity(table: 'stock_receipt_items')]
#[Index(['receipt_id'], name: 'stock_receipt_items_index_receipt_id')]
#[Index(['product_id'], name: 'stock_receipt_items_index_product_id')]
class StockReceiptItem
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $receiptId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $productId;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $sku;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $name;

    #[Column(type: 'string', length: 16)]
    private string $unit;

    #[Column(type: 'bigInteger')]
    private int $quantity;

    #[Column(type: 'bigInteger')]
    private int $unitCost;

    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRate = null;

    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'bigInteger')]
    private int $vatAmount;

    #[Column(type: 'string', length: 128, nullable: true)]
    private ?string $series = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $expiresAt = null;

    #[Column(type: 'integer')]
    private int $position;

    #[Column(type: 'timestamptz', typecast: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        int $receiptId,
        ?int $productId,
        ?string $sku,
        ?string $name,
        string $unit,
        int $quantity,
        int $unitCost,
        ?int $vatRate = null,
        ?string $series = null,
        ?DateTimeImmutable $expiresAt = null,
        int $position = 1,
    ) {
        if ($receiptId < 1) {
            throw new InvalidArgumentException('Приёмка обязательна для позиции.');
        }
        if ($productId !== null && $productId < 1) {
            throw new InvalidArgumentException('Товар позиции должен быть положительным id.');
        }
        $this->receiptId = $receiptId;
        $this->productId = $productId;
        $this->sku = self::normalizeLimited($sku, 64, 'Артикул');
        $this->name = self::normalizeLimited($name, 255, 'Наименование товара');
        $this->unit = self::assertUnit($unit);
        $this->quantity = self::assertQuantity($quantity);
        $this->unitCost = self::assertUnitCost($unitCost);
        $this->vatRate = self::assertVatRate($vatRate);
        $this->amount = $this->quantity * $this->unitCost;
        $this->vatAmount = Rounding::percentOf($this->amount, $this->vatRate ?? 0);
        $this->series = self::normalizeLimited($series, 128, 'Серия');
        $this->expiresAt = $expiresAt;
        if ($position < 1) {
            throw new InvalidArgumentException('Позиция должна быть положительной.');
        }
        $this->position = $position;
        $this->createdAt = new DateTimeImmutable();
    }

    public static function assertQuantity(int $quantity): int
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Количество товара должно быть положительным.');
        }

        return $quantity;
    }

    public static function assertUnitCost(int $unitCost): int
    {
        if ($unitCost < 0) {
            throw new InvalidArgumentException('Себестоимость не может быть отрицательной.');
        }

        return $unitCost;
    }

    public static function assertVatRate(?int $vatRate): ?int
    {
        if ($vatRate !== null && ($vatRate < 0 || $vatRate > 100)) {
            throw new InvalidArgumentException('Ставка НДС должна быть от 0 до 100.');
        }

        return $vatRate;
    }

    public static function assertUnit(string $unit): string
    {
        $unit = trim($unit);
        if ($unit === '' || mb_strlen($unit) > 16) {
            throw new InvalidArgumentException('Единица измерения должна быть длиной от 1 до 16 символов.');
        }

        return $unit;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReceiptId(): int
    {
        return $this->receiptId;
    }

    public function getProductId(): ?int
    {
        return $this->productId;
    }

    public function getSku(): ?string
    {
        return $this->sku;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getUnitCost(): int
    {
        return $this->unitCost;
    }

    public function getVatRate(): ?int
    {
        return $this->vatRate;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getVatAmount(): int
    {
        return $this->vatAmount;
    }

    public function getSeries(): ?string
    {
        return $this->series;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    private static function normalizeLimited(?string $value, int $max, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException($field . ' не должен превышать ' . $max . ' символов.');
        }

        return $value;
    }
}
