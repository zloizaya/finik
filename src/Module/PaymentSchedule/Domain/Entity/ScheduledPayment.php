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

namespace App\Module\PaymentSchedule\Domain\Entity;

use App\Module\PaymentSchedule\Domain\Enum\ScheduledPaymentDirection;
use App\Module\PaymentSchedule\Domain\Enum\ScheduledPaymentStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'scheduled_payments')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class ScheduledPayment
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $dueDate;

    /** Полная плановая сумма в копейках. */
    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'string(3)', defaultValue: 'RUB')]
    private string $currency = 'RUB';

    /** Направление: 'in' — поступление, 'out' — списание. */
    #[Column(type: 'string(4)')]
    private string $direction;

    /** Справочные id (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contractId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $invoiceId = null;

    /** План по кошельку (nullable — по всем кошелькам). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $walletId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $categoryId = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'string(16)', defaultValue: 'planned')]
    private string $status = 'planned';

    /** Справочный id проекта (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    /** Подразделение (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $departmentId = null;

    /** Уже оплаченная часть в копейках. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $paidAmount = 0;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $recurringRuleId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        DateTimeImmutable $dueDate,
        int $amount,
        string $direction,
        string $currency = 'RUB',
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?int $invoiceId = null,
        ?int $walletId = null,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $projectId = null,
    ) {
        $this->dueDate = $dueDate;
        $this->amount = $amount;
        $this->direction = $direction;
        $this->currency = $currency;
        $this->counterpartyId = $counterpartyId;
        $this->contractId = $contractId;
        $this->invoiceId = $invoiceId;
        $this->walletId = $walletId;
        $this->categoryId = $categoryId;
        $this->description = $description;
        $this->projectId = $projectId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDueDate(): DateTimeImmutable
    {
        return $this->dueDate;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function changeCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
    }

    public function getContractId(): ?int
    {
        return $this->contractId;
    }

    public function getInvoiceId(): ?int
    {
        return $this->invoiceId;
    }

    public function getWalletId(): ?int
    {
        return $this->walletId;
    }

    public function getCategoryId(): ?int
    {
        return $this->categoryId;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getPaidAmount(): int
    {
        return $this->paidAmount;
    }

    public function getRecurringRuleId(): ?int
    {
        return $this->recurringRuleId;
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
     * Невнесённая сумма (полная за вычетом оплаченной части).
     */
    public function getOutstanding(): int
    {
        return $this->amount - $this->paidAmount;
    }

    public function changeDetails(
        DateTimeImmutable $dueDate,
        int $amount,
        string $direction,
        string $currency,
        ?int $counterpartyId,
        ?int $contractId,
        ?int $invoiceId,
        ?int $walletId,
        ?int $categoryId,
        ?string $description,
        ?int $projectId = null,
    ): void {
        $this->dueDate = $dueDate;
        $this->amount = $amount;
        $this->direction = $direction;
        $this->currency = $currency;
        $this->counterpartyId = $counterpartyId;
        $this->contractId = $contractId;
        $this->invoiceId = $invoiceId;
        $this->walletId = $walletId;
        $this->categoryId = $categoryId;
        $this->description = $description;
        if (func_num_args() >= 11) {
            $this->projectId = $projectId;
        }
    }

    public function cancel(): void
    {
        $this->status = ScheduledPaymentStatus::CANCELLED->value;
    }

    public function markOverdue(): void
    {
        if ($this->status === ScheduledPaymentStatus::PLANNED->value
            || $this->status === ScheduledPaymentStatus::PARTIALLY_PAID->value
            || $this->status === ScheduledPaymentStatus::OVERDUE->value
        ) {
            $this->status = ScheduledPaymentStatus::OVERDUE->value;
        }
    }

    /**
     * Регистрирует оплату, пересчитывает status.
     *
     * @throws \LogicException если сумма превышает остаток.
     */
    public function registerPayment(int $paidAmount): void
    {
        if ($paidAmount <= 0) {
            throw new \LogicException('Payment amount must be positive.');
        }
        if ($paidAmount > $this->getOutstanding()) {
            throw new \LogicException('Payment amount exceeds outstanding balance.');
        }

        $this->paidAmount += $paidAmount;

        $this->status = $this->paidAmount >= $this->amount
            ? ScheduledPaymentStatus::PAID->value
            : ScheduledPaymentStatus::PARTIALLY_PAID->value;
    }

    public function isClosed(): bool
    {
        return $this->status === ScheduledPaymentStatus::CANCELLED->value
            || $this->status === ScheduledPaymentStatus::PAID->value;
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