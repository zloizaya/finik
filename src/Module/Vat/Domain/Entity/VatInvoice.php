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

namespace App\Module\Vat\Domain\Entity;

use App\Module\Vat\Domain\Enum\VatInvoiceKind;
use App\Module\Vat\Domain\Enum\VatInvoiceStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Счёт-фактура: регистр НДС по продажам (kind=sale) и покупкам (kind=purchase).
 * Суммы хранятся в минорных единицах (копейках), валюта — рубль (налоговая).
 */
#[Entity(table: 'vat_invoices')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class VatInvoice
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $number;

    #[Column(type: 'date')]
    private DateTimeImmutable $issuedAt;

    /** sale | purchase. */
    #[Column(type: 'string(16)')]
    private string $kind;

    /** draft | issued | paid | cancelled. */
    #[Column(type: 'string(16)', defaultValue: 'draft')]
    private string $status = 'draft';

    /** Справочный id контрагента (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    /** Справочный id контактного лица (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    /** Справочный id договора (опционально). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contractId = null;

    /** Справочный id счёта на оплату (опционально). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $invoiceId = null;

    /** Сумма без НДС (копейки). */
    #[Column(type: 'bigInteger')]
    private int $netAmount;

    /** Сумма НДС (копейки). */
    #[Column(type: 'bigInteger')]
    private int $vatAmount;

    /** Итоговая сумма с НДС (копейки). */
    #[Column(type: 'bigInteger')]
    private int $grossAmount;

    /** Ставка НДС, %. */
    #[Column(type: 'integer')]
    private int $vatRate;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $number,
        DateTimeImmutable $issuedAt,
        VatInvoiceKind $kind,
        ?int $counterpartyId,
        int $netAmount,
        int $vatAmount,
        int $grossAmount,
        int $vatRate,
        ?int $contractId = null,
        ?int $invoiceId = null,
        ?int $contactId = null,
    ) {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('VAT invoice requires a counterparty or a contact.');
        }

        $this->number = $number;
        $this->issuedAt = $issuedAt;
        $this->kind = $kind->value;
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->netAmount = $netAmount;
        $this->vatAmount = $vatAmount;
        $this->grossAmount = $grossAmount;
        $this->vatRate = $vatRate;
        $this->contractId = $contractId;
        $this->invoiceId = $invoiceId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getIssuedAt(): DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getContactId(): ?int
    {
        return $this->contactId;
    }

    public function changeRecipient(?int $counterpartyId, ?int $contactId): void
    {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('VAT invoice requires a counterparty or a contact.');
        }

        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
    }

    public function getContractId(): ?int
    {
        return $this->contractId;
    }

    public function getInvoiceId(): ?int
    {
        return $this->invoiceId;
    }

    public function getNetAmount(): int
    {
        return $this->netAmount;
    }

    public function getVatAmount(): int
    {
        return $this->vatAmount;
    }

    public function getGrossAmount(): int
    {
        return $this->grossAmount;
    }

    public function getVatRate(): int
    {
        return $this->vatRate;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isDraft(): bool
    {
        return $this->status === VatInvoiceStatus::DRAFT->value;
    }

    public function isIssued(): bool
    {
        return $this->status === VatInvoiceStatus::ISSUED->value;
    }

    public function isPaid(): bool
    {
        return $this->status === VatInvoiceStatus::PAID->value;
    }

    public function isCancelled(): bool
    {
        return $this->status === VatInvoiceStatus::CANCELLED->value;
    }

    /** Статусы, попадающие в книгу продаж/покупок. */
    public function isBooked(): bool
    {
        return $this->isIssued() || $this->isPaid();
    }

    public function changeNumber(string $number): void
    {
        $this->number = $number;
    }

    public function changeDetails(
        DateTimeImmutable $issuedAt,
        VatInvoiceKind $kind,
        ?int $counterpartyId,
        ?int $contractId,
        ?int $invoiceId,
        int $netAmount,
        int $vatAmount,
        int $grossAmount,
        int $vatRate,
        ?int $contactId = null,
    ): void {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('VAT invoice requires a counterparty or a contact.');
        }

        $this->issuedAt = $issuedAt;
        $this->kind = $kind->value;
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->contractId = $contractId;
        $this->invoiceId = $invoiceId;
        $this->netAmount = $netAmount;
        $this->vatAmount = $vatAmount;
        $this->grossAmount = $grossAmount;
        $this->vatRate = $vatRate;
    }

    public function issue(): void
    {
        $this->status = VatInvoiceStatus::ISSUED->value;
    }

    public function cancel(): void
    {
        $this->status = VatInvoiceStatus::CANCELLED->value;
    }

    public function markPaid(): void
    {
        $this->status = VatInvoiceStatus::PAID->value;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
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
