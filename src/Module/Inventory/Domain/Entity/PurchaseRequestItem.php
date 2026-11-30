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

use App\Module\Inventory\Domain\Exception\PurchaseRequestOverProcurementException;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Позиция заявки на закупку. Единица, цена и НДС — снапшоты на момент
 * создания: последующее изменение карточки товара не переписывает заявку.
 */
#[Entity(table: 'purchase_request_items')]
#[Index(['purchase_request_id'], name: 'purchase_request_items_index_request_id')]
#[Index(['product_id'], name: 'purchase_request_items_index_product_id')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PurchaseRequestItem
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $purchaseRequestId;

    /**
     * Товар может быть удалён: снапшот единицы/цены/примечания остаётся,
     * а связь с карточкой обнуляется (ON DELETE SET NULL).
     */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $productId;

    #[Column(type: 'integer')]
    private int $quantity;

    #[Column(type: 'string', length: 16)]
    private string $unit;

    /** Оценочная цена за единицу в копейках. */
    #[Column(type: 'bigInteger')]
    private int $estimatedUnitPrice;

    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRate = null;

    /** quantity × estimatedUnitPrice, копейки. */
    #[Column(type: 'bigInteger')]
    private int $totalAmount;

    #[Column(type: 'text', nullable: true)]
    private ?string $note = null;

    /** Сколько уже включено в партии закупок. */
    #[Column(type: 'integer', defaultValue: 0)]
    private int $procuredQuantity = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $purchaseRequestId,
        int $productId,
        int $quantity,
        string $unit,
        int $estimatedUnitPrice,
        ?int $vatRate = null,
        ?string $note = null,
    ) {
        $this->purchaseRequestId = self::assertPositiveId($purchaseRequestId, 'Purchase request');
        $this->productId = self::assertPositiveId($productId, 'Product');
        $this->quantity = self::assertQuantity($quantity);
        $this->unit = self::assertUnit($unit);
        $this->estimatedUnitPrice = self::assertPrice($estimatedUnitPrice);
        $this->vatRate = self::assertVatRate($vatRate);
        $this->note = self::normalizeNullable($note);
        $this->totalAmount = $this->quantity * $this->estimatedUnitPrice;
        $this->createdAt = new DateTimeImmutable();
    }

    public static function assertQuantity(int $quantity): int
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('Purchase request item quantity must be positive.');
        }

        return $quantity;
    }

    public static function assertUnit(string $unit): string
    {
        $unit = trim($unit);

        if ($unit === '' || mb_strlen($unit) > 16) {
            throw new \InvalidArgumentException('Purchase request item unit must be 1..16 characters.');
        }

        return $unit;
    }

    public static function assertPrice(int $price): int
    {
        if ($price < 0) {
            throw new \InvalidArgumentException('Purchase request item price must not be negative.');
        }

        return $price;
    }

    public static function assertVatRate(?int $vatRate): ?int
    {
        if ($vatRate === null) {
            return null;
        }

        if ($vatRate < 0 || $vatRate > 100) {
            throw new \InvalidArgumentException('VAT rate must be between 0 and 100.');
        }

        return $vatRate;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPurchaseRequestId(): int
    {
        return $this->purchaseRequestId;
    }

    public function getProductId(): ?int
    {
        return $this->productId;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function getEstimatedUnitPrice(): int
    {
        return $this->estimatedUnitPrice;
    }

    public function getVatRate(): ?int
    {
        return $this->vatRate;
    }

    public function getTotalAmount(): int
    {
        return $this->totalAmount;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getProcuredQuantity(): int
    {
        return $this->procuredQuantity;
    }

    public function getRemainingQuantity(): int
    {
        return $this->quantity - $this->procuredQuantity;
    }

    public function isFullyProcured(): bool
    {
        return $this->procuredQuantity >= $this->quantity;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Учитывает количество, включённое в партию. Больше заявленного
     * закупить нельзя — проверка дублируется CHECK-констрейнтом в БД.
     */
    public function procure(int $quantity): void
    {
        $quantity = self::assertQuantity($quantity);

        if ($this->procuredQuantity + $quantity > $this->quantity) {
            throw PurchaseRequestOverProcurementException::forItem(
                itemId: $this->id ?? 0,
                requested: $this->quantity,
                alreadyProcured: $this->procuredQuantity,
                requestedNow: $quantity,
            );
        }

        $this->procuredQuantity += $quantity;
    }

    private static function assertPositiveId(int $id, string $field): int
    {
        if ($id < 1) {
            throw new \InvalidArgumentException($field . ' id must be positive.');
        }

        return $id;
    }

    private static function normalizeNullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
