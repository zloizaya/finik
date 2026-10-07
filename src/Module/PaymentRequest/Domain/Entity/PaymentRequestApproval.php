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

use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use App\Module\PaymentRequest\Domain\Enum\PaymentApprovalStatus;
use App\Module\PaymentRequest\Domain\Enum\StepMode;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

#[Entity(table: 'payment_request_approvals')]
#[Index(['request_id', 'approver_id'], unique: true, name: 'u_payment_request_approvals_request_approver')]
#[Index(['status'], name: 'payment_request_approvals_index_status')]
class PaymentRequestApproval
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $requestId;

    #[Column(type: 'bigInteger')]
    private int $approverId;

    #[Column(type: 'integer', defaultValue: 1)]
    private int $order;

    /**
     * Режим шага, скопированный из маршрута на момент submit
     * (снапшот — решение детерминировано, даже если активный маршрут потом изменят).
     */
    #[Column(type: 'string', length: 10, defaultValue: 'all')]
    private string $mode;

    /**
     * Статус шага хранится строкой (Cycle не гидратирует enum из varchar).
     */
    #[Column(type: 'string', length: 20, defaultValue: 'pending')]
    private string $status;

    #[Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    #[Column(type: 'string', length: 20, defaultValue: 'web')]
    private string $decidedVia;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    public function __construct(
        int $requestId,
        int $approverId,
        int $order = 1,
        StepMode $mode = StepMode::ALL,
        DecidedVia $decidedVia = DecidedVia::WEB,
    ) {
        $this->requestId = $requestId;
        $this->approverId = $approverId;
        $this->order = $order;
        $this->mode = $mode->value;
        $this->status = PaymentApprovalStatus::PENDING->value;
        $this->decidedVia = $decidedVia->value;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRequestId(): int
    {
        return $this->requestId;
    }

    public function getApproverId(): int
    {
        return $this->approverId;
    }

    public function getOrder(): int
    {
        return $this->order;
    }

    public function getMode(): StepMode
    {
        return StepMode::from($this->mode);
    }

    public function getStatus(): PaymentApprovalStatus
    {
        return PaymentApprovalStatus::from($this->status);
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getDecidedVia(): DecidedVia
    {
        return DecidedVia::from($this->decidedVia);
    }

    public function getDecidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function isDecided(): bool
    {
        return $this->getStatus() !== PaymentApprovalStatus::PENDING;
    }

    public function approve(string $comment, DecidedVia $via, DateTimeImmutable $at): void
    {
        if ($this->isDecided()) {
            throw new \LogicException(sprintf(
                'Approval is already decided (status \'%s\').',
                $this->getStatus()->value,
            ));
        }
        $this->status = PaymentApprovalStatus::APPROVED->value;
        $this->comment = $comment;
        $this->decidedVia = $via->value;
        $this->decidedAt = $at;
    }

    public function reject(string $comment, DecidedVia $via, DateTimeImmutable $at): void
    {
        if ($this->isDecided()) {
            throw new \LogicException(sprintf(
                'Approval is already decided (status \'%s\').',
                $this->getStatus()->value,
            ));
        }
        $this->status = PaymentApprovalStatus::REJECTED->value;
        $this->comment = $comment;
        $this->decidedVia = $via->value;
        $this->decidedAt = $at;
    }
}