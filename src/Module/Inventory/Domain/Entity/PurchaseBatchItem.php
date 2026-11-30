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
use Cycle\Annotated\Annotation\Table\Index;
use InvalidArgumentException;

/**
 * Позиция партии закупки. Полностью копирует снапшоты заявки на момент
 * включения: товар, единицу, цену, НДС и примечание.
 */
#[Entity(table: 'purchase_batch_items')]
#[Index(['purchase_batch_id'], name: 'purchase_batch_items_index_batch_id')]
#[Index(['purchase_request_item_id'], name: 'purchase_batch_items_index_request_item_id')]
#[Index(['product_id'], name: 'purchase_batch_items_index_product_id')]
#[Index(['purchase_batch_id', 'purchase_request_item_id'], unique: true, name: 'u_purchase_batch_items_batch_request_item')]
class PurchaseBatchItem
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $purchaseBatchId;

    #[Column(type: 'bigInteger')]
    private int $purchaseRequestItemId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $productId;

    #[Column(type: 'integer')]
    private int $quantity;

    #[Column(type: 'string', length: 16)]
    private string $unit;

    #[Column(type: 'bigInteger')]
    private int $estimatedUnitPrice;

    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRate = null;

    #[Column(type: 'bigInteger')]
    private int $totalAmount;

    #[Column(type: 'text', nullable: true)]
    private ?string $note = null;

    public function __construct(
        int $purchaseBatchId,
        int $purchaseRequestItemId,
        ?int $productId,
        int $quantity,
        string $unit,
        int $estimatedUnitPrice,
        ?int $vatRate = null,
        ?string $note = null,
    ) {
        if ($purchaseBatchId < 1) {
            throw new InvalidArgumentException('Purchase batch id must be positive.');
        }
        if ($purchaseRequestItemId < 1) {
            throw new InvalidArgumentException('Purchase request item id must be positive.');
        }

        $this->purchaseBatchId = $purchaseBatchId;
        $this->purchaseRequestItemId = $purchaseRequestItemId;
        $this->productId = $productId;
        $this->quantity = PurchaseRequestItem::assertQuantity($quantity);
        $this->unit = PurchaseRequestItem::assertUnit($unit);
        $this->estimatedUnitPrice = PurchaseRequestItem::assertPrice($estimatedUnitPrice);
        $this->vatRate = PurchaseRequestItem::assertVatRate($vatRate);
        $this->note = self::normalizeNullable($note);
        $this->totalAmount = $this->quantity * $this->estimatedUnitPrice;
    }

    public static function fromRequestItem(
        int $purchaseBatchId,
        PurchaseRequestItem $requestItem,
        int $quantity,
    ): self {
        return new self(
            purchaseBatchId: $purchaseBatchId,
            purchaseRequestItemId: (int) $requestItem->getId(),
            productId: $requestItem->getProductId(),
            quantity: $quantity,
            unit: $requestItem->getUnit(),
            estimatedUnitPrice: $requestItem->getEstimatedUnitPrice(),
            vatRate: $requestItem->getVatRate(),
            note: $requestItem->getNote(),
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPurchaseBatchId(): int
    {
        return $this->purchaseBatchId;
    }

    public function getPurchaseRequestItemId(): int
    {
        return $this->purchaseRequestItemId;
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

    private static function normalizeNullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
