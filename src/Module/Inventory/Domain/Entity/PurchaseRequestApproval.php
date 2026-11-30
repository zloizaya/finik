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

use App\Module\Inventory\Domain\Enum\PurchaseApprovalStatus;
use App\Module\Inventory\Domain\Exception\PurchaseRequestApprovalException;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Строка согласования заявки на закупку.
 *
 * Заявка может иметь несколько упорядоченных шагов (`step`). Согласующий
 * определяется правом `purchase-request/approve`; шаги решаются по очереди,
 * заявка становится `approved` только после последнего шага.
 */
#[Entity(table: 'purchase_request_approvals')]
#[Index(['purchase_request_id', 'step'], unique: true, name: 'u_purchase_request_approvals_request_step')]
#[Index(['purchase_request_id'], name: 'purchase_request_approvals_index_request_id')]
#[Index(['status'], name: 'purchase_request_approvals_index_status')]
#[Index(['decided_by_user_id'], name: 'purchase_request_approvals_index_decided_by_user_id')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PurchaseRequestApproval
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $purchaseRequestId;

    /** Порядковый номер шага согласования, начиная с 1. */
    #[Column(type: 'integer', defaultValue: 1)]
    private int $step;

    #[Column(type: 'string', length: 16, defaultValue: 'pending')]
    private string $status;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $decidedByUserId = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(int $purchaseRequestId, int $step = 1)
    {
        if ($purchaseRequestId < 1) {
            throw new \InvalidArgumentException('Purchase request id must be positive.');
        }
        if ($step < 1) {
            throw new \InvalidArgumentException('Purchase request approval step must be positive.');
        }

        $this->purchaseRequestId = $purchaseRequestId;
        $this->step = $step;
        $this->status = PurchaseApprovalStatus::PENDING->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPurchaseRequestId(): int
    {
        return $this->purchaseRequestId;
    }

    public function getStep(): int
    {
        return $this->step;
    }

    public function getStatus(): PurchaseApprovalStatus
    {
        return PurchaseApprovalStatus::from($this->status);
    }

    public function getDecidedByUserId(): ?int
    {
        return $this->decidedByUserId;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getDecidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isDecided(): bool
    {
        return $this->getStatus() !== PurchaseApprovalStatus::PENDING;
    }

    public function approve(int $decidedByUserId, string $comment, DateTimeImmutable $at): void
    {
        $this->assertPending();
        $this->assertDecider($decidedByUserId);

        $this->status = PurchaseApprovalStatus::APPROVED->value;
        $this->decidedByUserId = $decidedByUserId;
        $this->comment = self::normalizeNullable($comment);
        $this->decidedAt = $at;
    }

    public function reject(int $decidedByUserId, string $comment, DateTimeImmutable $at): void
    {
        $this->assertPending();
        $this->assertDecider($decidedByUserId);

        $comment = trim($comment);
        if ($comment === '') {
            throw PurchaseRequestApprovalException::commentRequired();
        }

        $this->status = PurchaseApprovalStatus::REJECTED->value;
        $this->decidedByUserId = $decidedByUserId;
        $this->comment = $comment;
        $this->decidedAt = $at;
    }

    public function cancel(): void
    {
        if ($this->getStatus() === PurchaseApprovalStatus::PENDING) {
            $this->status = PurchaseApprovalStatus::CANCELLED->value;
        }
    }

    private function assertPending(): void
    {
        if ($this->getStatus() !== PurchaseApprovalStatus::PENDING) {
            throw PurchaseRequestApprovalException::alreadyDecided($this->getStatus()->value);
        }
    }

    private function assertDecider(int $decidedByUserId): void
    {
        if ($decidedByUserId < 1) {
            throw new \InvalidArgumentException('Decider id must be positive.');
        }
    }

    private static function normalizeNullable(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
