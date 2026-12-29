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

use App\Module\Inventory\Domain\Enum\StockMovementType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'stock_movements')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class StockMovement
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[RefersTo(target: Product::class, innerKey: 'product_id', fkAction: 'CASCADE')]
    private Product $product;

    #[RefersTo(target: Warehouse::class, innerKey: 'warehouse_id', fkAction: 'CASCADE')]
    private Warehouse $warehouse;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $toWarehouseId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $documentId = null;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $documentNumber = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $dealId = null;

    /** Приёмка товара, которой создано движение (null — ручное/иное). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $stockReceiptId = null;

    /** in|out|adjustment — см. StockMovementType. */
    #[Column(type: 'string(16)')]
    private string $type;

    /**
     * Количество: для in/out — положительное, для adjustment — знакопеременная
     * разница «факт − учёт». Влияние на остаток — {@see self::getSignedQuantity()}.
     */
    #[Column(type: 'bigInteger')]
    private int $quantity;

    /** Себестоимость единицы в копейках (входная цена для in, списанная для out). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $unitCost = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $date;

    /** Операция, которой оформлено движение (например, оплата поставщику). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $transactionId = null;

    /** Справочный id проекта (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Product $product,
        Warehouse $warehouse,
        StockMovementType $type,
        int $quantity,
        DateTimeImmutable $date,
        ?int $unitCost = null,
        ?int $transactionId = null,
        ?int $projectId = null,
        ?int $toWarehouseId = null,
        ?int $documentId = null,
        ?string $documentNumber = null,
        ?string $comment = null,
        ?int $dealId = null,
        ?int $stockReceiptId = null,
    ) {
        $this->product = $product;
        $this->warehouse = $warehouse;
        $this->type = $type->value;
        $this->date = $date;
        $this->createdAt = new DateTimeImmutable();
        $this->changeQuantity($quantity);
        $this->changeUnitCost($unitCost);
        $this->transactionId = $transactionId;
        $this->projectId = $projectId;
        $this->toWarehouseId = $toWarehouseId;
        $this->documentId = $documentId;
        $this->documentNumber = $documentNumber;
        $this->comment = $comment;
        $this->stockReceiptId = $stockReceiptId;
        $this->changeDealId($dealId);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProduct(): Product
    {
        return $this->product;
    }

    public function getWarehouse(): Warehouse
    {
        return $this->warehouse;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getTypeEnum(): StockMovementType
    {
        return StockMovementType::from($this->type);
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    /** Количество с учётом знака: in +, out −, adjustment — как задано. */
    public function getSignedQuantity(): int
    {
        return $this->signedQuantityFor($this->quantity);
    }

    /**
     * Знаковое количество для произвольного (в том числе ещё не применённого)
     * количества — нужно сервису, чтобы прикинуть остаток «как если бы движение
     * уже было таким» и не дублировать правила знака.
     */
    public function signedQuantityFor(int $quantity): int
    {
        $type = $this->getTypeEnum();

        return $type->isSigned() ? $quantity : $type->sign() * $quantity;
    }

    public function getUnitCost(): ?int
    {
        return $this->unitCost;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function changeQuantity(int $quantity): void
    {
        $type = $this->getTypeEnum();

        if ($type->requiresPositiveQuantity() && $quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be positive for ' . $type->value . ' movement.');
        }

        if ($type->allowsNegativeQuantity() && $quantity === 0) {
            throw new InvalidArgumentException('Adjustment quantity must not be zero.');
        }

        $this->quantity = $quantity;
    }

    public function changeUnitCost(?int $unitCost): void
    {
        if ($unitCost !== null && $unitCost < 0) {
            throw new InvalidArgumentException('Unit cost must not be negative.');
        }

        $this->unitCost = $unitCost;
    }

    public function changeDate(DateTimeImmutable $date): void
    {
        $this->date = $date;
    }

    public function changeTransaction(?int $transactionId): void
    {
        $this->transactionId = $transactionId;
    }

    public function changeWarehouse(Warehouse $warehouse): void
    {
        $this->warehouse = $warehouse;
    }

    /** Сумма движения в копейках (для отчётов): signed quantity × себестоимость. */
    public function getTotalCost(): int
    {
        return $this->getSignedQuantity() * ($this->unitCost ?? 0);
    }

    public function getToWarehouseId(): ?int
    {
        return $this->toWarehouseId;
    }

    public function getDocumentId(): ?int
    {
        return $this->documentId;
    }

    public function getDocumentNumber(): ?string
    {
        return $this->documentNumber;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function changeToWarehouseId(?int $toWarehouseId): void
    {
        $this->toWarehouseId = $toWarehouseId;
    }

    public function changeDocument(?int $documentId, ?string $documentNumber): void
    {
        $this->documentId = $documentId;
        $this->documentNumber = $documentNumber;
    }

    public function changeComment(?string $comment): void
    {
        $this->comment = $comment;
    }

    public function signedQuantityForWarehouse(int $warehouseId): int
    {
        $type = $this->getTypeEnum();
        if ($type === StockMovementType::MOVE) {
            if ($this->toWarehouseId === $warehouseId) {
                return $this->quantity;
            }
            if ((int) $this->getWarehouse()->getId() === $warehouseId) {
                return -$this->quantity;
            }

            return 0;
        }

        if ((int) $this->getWarehouse()->getId() !== $warehouseId) {
            return 0;
        }

        return $this->signedQuantityFor($this->quantity);
    }

    public function getDealId(): ?int
    {
        return $this->dealId;
    }

    public function getStockReceiptId(): ?int
    {
        return $this->stockReceiptId;
    }

    public function changeStockReceiptId(?int $stockReceiptId): void
    {
        if ($stockReceiptId !== null && $stockReceiptId < 1) {
            throw new InvalidArgumentException('Stock receipt ID must be positive.');
        }
        $this->stockReceiptId = $stockReceiptId;
    }

    public function changeDealId(?int $dealId): void
    {
        if ($dealId !== null && $dealId < 1) {
            throw new InvalidArgumentException('Deal ID must be positive.');
        }
        $this->dealId = $dealId;
    }
}
