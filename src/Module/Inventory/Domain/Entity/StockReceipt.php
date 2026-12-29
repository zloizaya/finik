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

use App\Module\Inventory\Domain\Enum\StockReceiptStatus;
use App\Module\Inventory\Domain\Exception\StockReceiptNotEditableException;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Приёмка товаров на склад. Черновик редактируется, проведённая — read-only.
 */
#[Entity(table: 'stock_receipts')]
#[Index(['number'], unique: true, name: 'u_stock_receipts_number')]
#[Index(['status'], name: 'stock_receipts_index_status')]
#[Index(['warehouse_id'], name: 'stock_receipts_index_warehouse_id')]
#[Index(['date'], name: 'stock_receipts_index_date')]
#[Index(['counterparty_id'], name: 'stock_receipts_index_counterparty_id')]
class StockReceipt
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $number;

    #[Column(type: 'date')]
    private DateTimeImmutable $date;

    #[Column(type: 'bigInteger')]
    private int $warehouseId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    #[Column(type: 'string', length: 16, defaultValue: 'draft')]
    private string $status = self::STATUS_DRAFT;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $totalQuantity = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $totalAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $totalVat = 0;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $createdById = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $postedById = null;

    #[Column(type: 'timestamptz', typecast: 'datetime', nullable: true)]
    private ?DateTimeImmutable $postedAt = null;

    #[Column(type: 'timestamptz', typecast: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'timestamptz', typecast: 'datetime')]
    private DateTimeImmutable $updatedAt;

    #[Column(type: 'string', length: 128, nullable: true)]
    private ?string $idempotencyKey = null;

    public function __construct(
        string $number,
        DateTimeImmutable $date,
        int $warehouseId,
        ?int $counterpartyId = null,
        ?string $comment = null,
        ?int $createdById = null,
        ?string $idempotencyKey = null,
    ) {
        $this->number = self::assertNumber($number);
        $this->date = $date;
        $this->warehouseId = self::assertPositiveId($warehouseId, 'Warehouse');
        $this->counterpartyId = $counterpartyId === null
            ? null
            : self::assertPositiveId($counterpartyId, 'Counterparty');
        $this->comment = self::normalizeNullable($comment);
        $this->createdById = $createdById === null
            ? null
            : self::assertPositiveId($createdById, 'Created by');
        $this->idempotencyKey = self::normalizeNullable($idempotencyKey);
        $this->status = self::STATUS_DRAFT;
        $this->totalQuantity = 0;
        $this->totalAmount = 0;
        $this->totalVat = 0;
        $this->createdAt = new DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public static function assertNumber(string $number): string
    {
        $number = trim($number);
        if ($number === '') {
            throw new InvalidArgumentException('Номер приёмки не может быть пустым.');
        }
        if (mb_strlen($number) > 64) {
            throw new InvalidArgumentException('Номер приёмки не должен превышать 64 символа.');
        }

        return $number;
    }

    public static function assertPositiveId(int $id, string $field): int
    {
        if ($id < 1) {
            throw new InvalidArgumentException($field . ' id должен быть положительным.');
        }

        return $id;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    public function getWarehouseId(): int
    {
        return $this->warehouseId;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getStatus(): StockReceiptStatus
    {
        return StockReceiptStatus::from($this->status);
    }

    public function getStatusValue(): string
    {
        return $this->status;
    }

    public function getTotalQuantity(): int
    {
        return $this->totalQuantity;
    }

    public function getTotalAmount(): int
    {
        return $this->totalAmount;
    }

    public function getTotalVat(): int
    {
        return $this->totalVat;
    }

    public function getCreatedById(): ?int
    {
        return $this->createdById;
    }

    public function getPostedById(): ?int
    {
        return $this->postedById;
    }

    public function getPostedAt(): ?DateTimeImmutable
    {
        return $this->postedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function assertDraft(): void
    {
        if (!$this->isDraft()) {
            throw StockReceiptNotEditableException::posted($this->id ?? 0);
        }
    }

    public function changeDetails(
        string $number,
        DateTimeImmutable $date,
        int $warehouseId,
        ?int $counterpartyId,
        ?string $comment,
    ): void {
        $this->assertDraft();
        $this->number = self::assertNumber($number);
        $this->date = $date;
        $this->warehouseId = self::assertPositiveId($warehouseId, 'Warehouse');
        $this->counterpartyId = $counterpartyId === null
            ? null
            : self::assertPositiveId($counterpartyId, 'Counterparty');
        $this->comment = self::normalizeNullable($comment);
        $this->touch();
    }

    public function applyTotals(int $totalQuantity, int $totalAmount, int $totalVat): void
    {
        if ($totalQuantity < 0) {
            throw new InvalidArgumentException('Итоговое количество не может быть отрицательным.');
        }
        if ($totalAmount < 0 || $totalVat < 0) {
            throw new InvalidArgumentException('Итоговая сумма не может быть отрицательной.');
        }
        $this->totalQuantity = $totalQuantity;
        $this->totalAmount = $totalAmount;
        $this->totalVat = $totalVat;
        $this->touch();
    }

    public function markPosted(int $postedById, DateTimeImmutable $at): void
    {
        if (!$this->isDraft()) {
            throw StockReceiptNotEditableException::posted($this->id ?? 0);
        }
        $this->status = self::STATUS_POSTED;
        $this->postedById = self::assertPositiveId($postedById, 'Posted by');
        $this->postedAt = $at;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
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
