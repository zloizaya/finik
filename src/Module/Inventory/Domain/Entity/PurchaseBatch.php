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

use App\Module\Inventory\Domain\Enum\PurchaseBatchKind;
use App\Module\Inventory\Domain\Enum\PurchaseBatchStatus;
use App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Партия закупки: сформированный закупщиком набор позиций согласованных
 * заявок. Склад, желаемая дата и поставщик опциональны.
 */
#[Entity(table: 'purchase_batches')]
#[Index(['number'], unique: true, name: 'u_purchase_batches_number')]
#[Index(['status'], name: 'purchase_batches_index_status')]
#[Index(['warehouse_id'], name: 'purchase_batches_index_warehouse_id')]
#[Index(['supplier_id'], name: 'purchase_batches_index_supplier_id')]
#[Index(['buyer_id'], name: 'purchase_batches_index_buyer_id')]
#[Index(['desired_date'], name: 'purchase_batches_index_desired_date')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PurchaseBatch
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $number;

    #[Column(type: 'string', length: 16, defaultValue: 'purchase')]
    private string $kind;

    /** Статус строкой: Cycle не гидратирует enum из varchar. */
    #[Column(type: 'string', length: 20, defaultValue: 'draft')]
    private string $status;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $warehouseId = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $desiredDate = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $supplierId = null;

    #[Column(type: 'bigInteger')]
    private int $buyerId;

    #[Column(type: 'bigInteger')]
    private int $totalAmount;

    #[Column(type: 'string', length: 3, defaultValue: 'RUB')]
    private string $currency = 'RUB';

    #[Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $pdfGeneratedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $sentAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $number,
        int $buyerId,
        int $totalAmount,
        PurchaseBatchKind $kind = PurchaseBatchKind::PURCHASE,
        ?int $warehouseId = null,
        ?DateTimeImmutable $desiredDate = null,
        ?int $supplierId = null,
        ?string $notes = null,
        string $currency = 'RUB',
    ) {
        $this->number = self::assertNumber($number);
        $this->buyerId = self::assertPositiveId($buyerId, 'Buyer');
        $this->totalAmount = self::assertAmount($totalAmount);
        $this->kind = $kind->value;
        $this->warehouseId = $warehouseId;
        $this->desiredDate = $desiredDate;
        $this->supplierId = $supplierId;
        $this->notes = self::normalizeNullable($notes);
        $this->currency = PurchaseRequest::assertCurrency($currency);
        $this->status = PurchaseBatchStatus::DRAFT->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public static function assertNumber(string $number): string
    {
        $number = trim($number);

        if ($number === '') {
            throw new \InvalidArgumentException('Purchase batch number must not be empty.');
        }

        return $number;
    }

    public static function assertAmount(int $amount): int
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('Purchase batch total amount must not be negative.');
        }

        return $amount;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getKind(): PurchaseBatchKind
    {
        return PurchaseBatchKind::from($this->kind);
    }

    public function getStatus(): PurchaseBatchStatus
    {
        return PurchaseBatchStatus::from($this->status);
    }

    public function getWarehouseId(): ?int
    {
        return $this->warehouseId;
    }

    public function getDesiredDate(): ?DateTimeImmutable
    {
        return $this->desiredDate;
    }

    public function getSupplierId(): ?int
    {
        return $this->supplierId;
    }

    public function getBuyerId(): int
    {
        return $this->buyerId;
    }

    public function getTotalAmount(): int
    {
        return $this->totalAmount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getPdfGeneratedAt(): ?DateTimeImmutable
    {
        return $this->pdfGeneratedAt;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function linkWarehouse(?int $warehouseId): void
    {
        $this->warehouseId = $warehouseId;
    }

    public function linkSupplier(?int $supplierId): void
    {
        $this->supplierId = $supplierId;
    }

    public function changeDesiredDate(?DateTimeImmutable $desiredDate): void
    {
        $this->desiredDate = $desiredDate;
    }

    public function changeNotes(?string $notes): void
    {
        $this->notes = self::normalizeNullable($notes);
    }

    public function markPdfGenerated(DateTimeImmutable $at): void
    {
        if ($this->getStatus() !== PurchaseBatchStatus::DRAFT) {
            throw PurchaseRequestInvalidTransitionException::fromState(
                $this->getStatus()->value,
                PurchaseBatchStatus::PDF_GENERATED->value,
            );
        }

        $this->status = PurchaseBatchStatus::PDF_GENERATED->value;
        $this->pdfGeneratedAt = $at;
    }

    public function markSent(DateTimeImmutable $at): void
    {
        if (
            !in_array(
                $this->getStatus(),
                [PurchaseBatchStatus::DRAFT, PurchaseBatchStatus::PDF_GENERATED],
                true,
            )
        ) {
            throw PurchaseRequestInvalidTransitionException::fromState(
                $this->getStatus()->value,
                PurchaseBatchStatus::SENT->value,
            );
        }

        $this->status = PurchaseBatchStatus::SENT->value;
        $this->sentAt = $at;
    }

    public function close(): void
    {
        if (
            !in_array(
                $this->getStatus(),
                [
                    PurchaseBatchStatus::DRAFT,
                    PurchaseBatchStatus::PDF_GENERATED,
                    PurchaseBatchStatus::SENT,
                ],
                true,
            )
        ) {
            throw PurchaseRequestInvalidTransitionException::fromState(
                $this->getStatus()->value,
                PurchaseBatchStatus::CLOSED->value,
            );
        }

        $this->status = PurchaseBatchStatus::CLOSED->value;
    }

    public function cancel(): void
    {
        if (
            in_array(
                $this->getStatus(),
                [PurchaseBatchStatus::CLOSED, PurchaseBatchStatus::CANCELLED],
                true,
            )
        ) {
            throw PurchaseRequestInvalidTransitionException::fromState(
                $this->getStatus()->value,
                PurchaseBatchStatus::CANCELLED->value,
            );
        }

        $this->status = PurchaseBatchStatus::CANCELLED->value;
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
