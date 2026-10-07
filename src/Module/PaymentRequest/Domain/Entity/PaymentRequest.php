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

namespace App\Module\PaymentRequest\Domain\Entity;

use App\Module\PaymentRequest\Domain\Enum\PaymentRequestStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'payment_requests')]
#[Index(['number'], unique: true, name: 'u_payment_requests_number')]
#[Index(['status'], name: 'payment_requests_index_status')]
#[Index(['project_id'], name: 'payment_requests_index_project_id')]
#[Index(['budget_id'], name: 'payment_requests_index_budget_id')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PaymentRequest
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $number;

    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'string', length: 3, defaultValue: 'RUB')]
    private string $currency;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $budgetId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $walletId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $categoryId = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $dueDate;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'bigInteger')]
    private int $createdBy;

    /**
     * Статус хранится строкой: Cycle не гидратирует enum-тип из varchar
     * (см. комментарий в `ApprovalRequest::$status`).
     */
    #[Column(type: 'string', length: 20, defaultValue: 'draft')]
    private string $status;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $scheduledPaymentId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $number,
        int $amount,
        string $currency,
        DateTimeImmutable $dueDate,
        int $createdBy,
        ?int $projectId = null,
        ?int $budgetId = null,
        ?int $counterpartyId = null,
        ?int $walletId = null,
        ?int $categoryId = null,
        ?string $description = null,
    ) {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Amount must be positive');
        }

        $this->number = $number;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->dueDate = $dueDate;
        $this->createdBy = $createdBy;
        $this->projectId = $projectId;
        $this->budgetId = $budgetId;
        $this->counterpartyId = $counterpartyId;
        $this->walletId = $walletId;
        $this->categoryId = $categoryId;
        $this->description = $description;
        $this->status = PaymentRequestStatus::DRAFT->value;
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

    public function getStatus(): PaymentRequestStatus
    {
        return PaymentRequestStatus::from($this->status);
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function getBudgetId(): ?int
    {
        return $this->budgetId;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getWalletId(): ?int
    {
        return $this->walletId;
    }

    public function getCategoryId(): ?int
    {
        return $this->categoryId;
    }

    public function getDueDate(): DateTimeImmutable
    {
        return $this->dueDate;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCreatedBy(): int
    {
        return $this->createdBy;
    }

    public function getDecidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getPaidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getScheduledPaymentId(): ?int
    {
        return $this->scheduledPaymentId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Amount must be positive');
        }
        $this->amount = $amount;
    }

    public function changeCurrency(string $currency): void
    {
        $this->currency = $currency;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function changeBudget(?int $budgetId): void
    {
        $this->budgetId = $budgetId;
    }

    public function changeCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
    }

    public function changeWallet(?int $walletId): void
    {
        $this->walletId = $walletId;
    }

    public function changeCategory(?int $categoryId): void
    {
        $this->categoryId = $categoryId;
    }

    public function changeDueDate(DateTimeImmutable $dueDate): void
    {
        $this->dueDate = $dueDate;
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function submit(): void
    {
        if ($this->getStatus() !== PaymentRequestStatus::DRAFT) {
            throw new \LogicException('Only draft requests can be submitted');
        }
        $this->status = PaymentRequestStatus::PENDING->value;
    }

    public function markApproved(DateTimeImmutable $at): void
    {
        $this->status = PaymentRequestStatus::APPROVED->value;
        $this->decidedAt = $at;
    }

    public function markRejected(DateTimeImmutable $at): void
    {
        $this->status = PaymentRequestStatus::REJECTED->value;
        $this->decidedAt = $at;
    }

    public function markPaid(DateTimeImmutable $at): void
    {
        $this->status = PaymentRequestStatus::PAID->value;
        $this->paidAt = $at;
    }

    public function linkScheduledPayment(int $scheduledPaymentId): void
    {
        $this->scheduledPaymentId = $scheduledPaymentId;
    }
}