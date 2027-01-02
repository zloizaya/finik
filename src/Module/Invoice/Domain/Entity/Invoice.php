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

namespace App\Module\Invoice\Domain\Entity;

use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Enum\InvoiceStatus;
use App\Module\Invoice\Domain\ValueObject\InvoiceTotals;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'invoices')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Invoice
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $number;

    #[Column(type: 'date')]
    private DateTimeImmutable $issuedAt;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $dueAt = null;

    /** Итоговая сумма счёта к оплате в копейках (после скидок). */
    #[Column(type: 'bigInteger')]
    private int $amount;

    /** Сумма до скидок: база позиций либо ручная сумма до скидки по счёту. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $subtotal = 0;

    /** Скидка по счёту, процент 0..100. */
    #[Column(type: 'integer', defaultValue: 0)]
    private int $discountPercent = 0;

    /** Сумма скидок строк, копейки. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $lineDiscountAmount = 0;

    /** Сумма скидки по счёту, копейки. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $invoiceDiscountAmount = 0;

    /** Сумма НДС по строкам, копейки. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $vatAmount = 0;

    /** Уже оплачено (копейки, денормализованный остаток). */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $paidAmount = 0;

    #[Column(type: 'string(3)', defaultValue: 'RUB')]
    private string $currency = 'RUB';

    #[Column(type: 'string(16)', defaultValue: 'draft')]
    private string $status = 'draft';

    #[Column(type: 'string(16)')]
    private string $kind;

    /** Справочный id контрагента (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    /** Контактное лицо контрагента (опционально). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    /** Справочный id договора (опционально). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contractId = null;

    /** Справочный id проекта (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    /** Справочный id юрлица (группа компаний). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    /** Выбранные реквизиты юрлица (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityRequisiteId = null;

    /** Выбранные банковские реквизиты контрагента (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyRequisiteId = null;

    /** Сделка CRM, к которой относится счёт (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $dealId = null;

    /** Подразделение (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $departmentId = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $number,
        ?int $counterpartyId,
        InvoiceKind $kind,
        DateTimeImmutable $issuedAt,
        int $amount,
        ?DateTimeImmutable $dueAt = null,
        ?int $contractId = null,
        string $currency = 'RUB',
        ?string $description = null,
        ?int $projectId = null,
        ?int $legalEntityId = null,
        ?int $dealId = null,
        ?int $contactId = null,
        int $discountPercent = 0,
        ?int $legalEntityRequisiteId = null,
        ?int $counterpartyRequisiteId = null,
    ) {
        if ($dealId !== null && $dealId < 1) {
            throw new \InvalidArgumentException('Invoice deal id must be positive.');
        }

        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('Invoice requires counterparty or contact.');
        }

        $this->number = $number;
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->kind = $kind->value;
        $this->issuedAt = $issuedAt;
        $this->discountPercent = self::assertDiscountPercent($discountPercent);
        $totals = InvoiceTotals::manual($amount, $this->discountPercent);
        $this->subtotal = $totals->subtotal;
        $this->lineDiscountAmount = $totals->lineDiscountAmount;
        $this->invoiceDiscountAmount = $totals->invoiceDiscountAmount;
        $this->amount = $totals->amount;
        $this->vatAmount = $totals->vatAmount;
        $this->dueAt = $dueAt;
        $this->contractId = $contractId;
        $this->currency = $currency;
        $this->description = $description;
        $this->projectId = $projectId;
        $this->legalEntityId = $legalEntityId;
        $this->dealId = $dealId;
        $this->legalEntityRequisiteId = $legalEntityRequisiteId;
        $this->counterpartyRequisiteId = $counterpartyRequisiteId;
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

    public function getDueAt(): ?DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getTotalAmount(): int
    {
        return $this->amount;
    }

    public function getSubtotal(): int
    {
        return $this->subtotal;
    }

    public function getDiscountPercent(): int
    {
        return $this->discountPercent;
    }

    public function getLineDiscountAmount(): int
    {
        return $this->lineDiscountAmount;
    }

    public function getInvoiceDiscountAmount(): int
    {
        return $this->invoiceDiscountAmount;
    }

    public function getVatAmount(): int
    {
        return $this->vatAmount;
    }

    public function getPaidAmount(): int
    {
        return $this->paidAmount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getContactId(): ?int
    {
        return $this->contactId;
    }

    public function getContractId(): ?int
    {
        return $this->contractId;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function changeCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
    }

    public function changeContact(?int $contactId): void
    {
        $this->contactId = $contactId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    public function getLegalEntityRequisiteId(): ?int
    {
        return $this->legalEntityRequisiteId;
    }

    public function changeLegalEntityRequisiteId(?int $legalEntityRequisiteId): void
    {
        $this->legalEntityRequisiteId = $legalEntityRequisiteId;
    }

    public function getCounterpartyRequisiteId(): ?int
    {
        return $this->counterpartyRequisiteId;
    }

    public function changeCounterpartyRequisiteId(?int $counterpartyRequisiteId): void
    {
        $this->counterpartyRequisiteId = $counterpartyRequisiteId;
    }

    public function getDealId(): ?int
    {
        return $this->dealId;
    }

    public function changeDealId(?int $dealId): void
    {
        if ($dealId !== null && $dealId < 1) {
            throw new \InvalidArgumentException('Invoice deal id must be positive.');
        }

        $this->dealId = $dealId;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isPaid(): bool
    {
        return $this->status === InvoiceStatus::PAID->value;
    }

    public function isCancelled(): bool
    {
        return $this->status === InvoiceStatus::CANCELLED->value;
    }

    public function isSettled(): bool
    {
        return $this->status === InvoiceStatus::PAID->value || $this->status === InvoiceStatus::CANCELLED->value;
    }

    public function changeDetails(
        DateTimeImmutable $issuedAt,
        ?DateTimeImmutable $dueAt,
        int $amount,
        string $currency,
        ?int $counterpartyId,
        ?int $contractId,
        ?string $description,
        ?int $contactId = null,
        ?int $discountPercent = null,
    ): void {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('Invoice requires counterparty or contact.');
        }

        if ($discountPercent !== null) {
            $this->discountPercent = self::assertDiscountPercent($discountPercent);
        }

        $this->issuedAt = $issuedAt;
        $this->dueAt = $dueAt;
        $this->currency = $currency;
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->contractId = $contractId;
        $this->description = $description;
        $this->applyCalculatedTotals(InvoiceTotals::manual($amount, $this->discountPercent));
    }

    public function changeDiscountPercent(int $discountPercent): void
    {
        $this->discountPercent = self::assertDiscountPercent($discountPercent);
        $this->applyCalculatedTotals(InvoiceTotals::manual($this->subtotal, $this->discountPercent));
    }

    /**
     * Применяет рассчитанные итоги (позиции или ручной счёт) с проверкой
     * правила «сумма не меньше уже оплаченной».
     */
    public function applyCalculatedTotals(InvoiceTotals $totals): void
    {
        if ($totals->subtotal < 0 || $totals->lineDiscountAmount < 0
            || $totals->invoiceDiscountAmount < 0 || $totals->vatAmount < 0
        ) {
            throw new \InvalidArgumentException('Суммы счёта не могут быть отрицательными.');
        }

        $this->changeAmount($totals->amount);
        $this->subtotal = $totals->subtotal;
        $this->lineDiscountAmount = $totals->lineDiscountAmount;
        $this->invoiceDiscountAmount = $totals->invoiceDiscountAmount;
        $this->vatAmount = $totals->vatAmount;
    }

    public function changeAmount(int $amount): void
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('Сумма счёта не может быть отрицательной.');
        }
        if ($amount < $this->paidAmount) {
            throw new \InvalidArgumentException('Сумма счёта не может быть меньше оплаченной суммы.');
        }

        $this->amount = $amount;
        if ($this->paidAmount >= $amount && $amount > 0) {
            $this->status = InvoiceStatus::PAID->value;
        } elseif ($this->paidAmount > 0) {
            $this->status = InvoiceStatus::PARTIALLY_PAID->value;
        }
    }

    private static function assertDiscountPercent(int $discountPercent): int
    {
        if ($discountPercent < 0 || $discountPercent > 100) {
            throw new \InvalidArgumentException('Скидка должна быть от 0 до 100%.');
        }

        return $discountPercent;
    }

    public function changeNumber(string $number): void
    {
        $this->number = $number;
    }

    public function send(): void
    {
        if ($this->isCancelled()) {
            return;
        }
        $this->status = InvoiceStatus::SENT->value;
    }

    public function cancel(): void
    {
        $this->status = InvoiceStatus::CANCELLED->value;
    }

    public function markOverdue(): void
    {
        if (!$this->isSettled() && $this->dueAt !== null) {
            $this->status = InvoiceStatus::OVERDUE->value;
        }
    }

    public function registerPayment(int $paymentAmount): void
    {
        $this->paidAmount += $paymentAmount;

        if ($this->paidAmount >= $this->amount) {
            $this->status = InvoiceStatus::PAID->value;
        } elseif ($this->paidAmount > 0) {
            $this->status = InvoiceStatus::PARTIALLY_PAID->value;
        }
    }

    /**
     * Откат платежа: операция, оплатившая счёт, удалена — счёт должен
     * вернуться в неоплаченное состояние, иначе он навсегда остался бы
     * оплаченным (а счёт с платежами удалить нельзя).
     */
    public function reversePayment(int $paymentAmount): void
    {
        $this->paidAmount = max(0, $this->paidAmount - $paymentAmount);

        if ($this->paidAmount >= $this->amount) {
            $this->status = InvoiceStatus::PAID->value;
        } elseif ($this->paidAmount > 0) {
            $this->status = InvoiceStatus::PARTIALLY_PAID->value;
        } elseif (
            $this->status === InvoiceStatus::PAID->value
            || $this->status === InvoiceStatus::PARTIALLY_PAID->value
        ) {
            $this->status = InvoiceStatus::SENT->value;
        }
    }

    public function getOutstanding(): int
    {
        return $this->amount - $this->paidAmount;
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
    public function getDepartmentId(): ?int
    {
        return $this->departmentId;
    }

    public function changeDepartment(?int $departmentId): void
    {
        $this->departmentId = $departmentId;
    }

}