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

    /** Сумма счёта в копейках. */
    #[Column(type: 'bigInteger')]
    private int $amount;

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
        $this->amount = $amount;
        $this->dueAt = $dueAt;
        $this->contractId = $contractId;
        $this->currency = $currency;
        $this->description = $description;
        $this->projectId = $projectId;
        $this->legalEntityId = $legalEntityId;
        $this->dealId = $dealId;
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
    ): void {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('Invoice requires counterparty or contact.');
        }

        $this->issuedAt = $issuedAt;
        $this->dueAt = $dueAt;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->contractId = $contractId;
        $this->description = $description;
    }

    public function changeAmount(int $amount): void
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('Invoice amount must not be negative.');
        }
        if ($amount < $this->paidAmount) {
            throw new \InvalidArgumentException('Invoice amount cannot be less than paid amount.');
        }

        $this->amount = $amount;
        if ($this->paidAmount >= $amount && $amount > 0) {
            $this->status = InvoiceStatus::PAID->value;
        } elseif ($this->paidAmount > 0) {
            $this->status = InvoiceStatus::PARTIALLY_PAID->value;
        }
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