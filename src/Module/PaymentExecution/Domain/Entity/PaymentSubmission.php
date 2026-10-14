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

namespace App\Module\PaymentExecution\Domain\Entity;

use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Попытка передачи платежа «на исполнение» в банк (этап P3).
 *
 * Одна заявка на оплату может передаваться несколько раз (например, после
 * отзыва или повторной отправки) — каждая попытка отдельная строка; текущий
 * статус платежа — последняя запись по `paymentRequestId`.
 *
 * `channel` — код `PaymentChannelInterface` (`file_1c`|`bank_api`|`webhook`);
 * `externalId` — идентификатор платежа у банка (для `file_1c` всегда null).
 *
 * Статус хранится строкой: Cycle не гидратирует enum из varchar.
 */
#[Entity(table: 'payment_submissions')]
#[Index(['payment_request_id', 'created_at'], name: 'payment_submissions_index_request_created')]
#[Index(['external_id'], name: 'payment_submissions_index_external_id')]
#[Index(['status'], name: 'payment_submissions_index_status')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PaymentSubmission
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $paymentRequestId;

    #[Column(type: 'string', length: 32)]
    private string $channel;

    /** @see PaymentStatus */
    #[Column(type: 'string', length: 32, defaultValue: 'pending_signature')]
    private string $status;

    #[Column(type: 'string', length: 128, nullable: true)]
    private ?string $externalId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $exportId = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $message = null;

    /** Сырой ответ провайдера/канала для журнала (JSON). */
    #[Column(type: 'text', nullable: true)]
    private ?string $payload = null;

    #[Column(type: 'bigInteger')]
    private int $createdBy;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $paymentRequestId,
        string $channel,
        PaymentStatus $status,
        int $createdBy,
        ?string $externalId = null,
        ?int $exportId = null,
        ?string $message = null,
        ?string $payload = null,
    ) {
        if ($paymentRequestId <= 0) {
            throw new InvalidArgumentException('Payment request id must be positive.');
        }
        if (trim($channel) === '') {
            throw new InvalidArgumentException('Channel must not be empty.');
        }

        $this->paymentRequestId = $paymentRequestId;
        $this->channel = $channel;
        $this->status = $status->value;
        $this->createdBy = $createdBy;
        $this->externalId = $externalId;
        $this->exportId = $exportId;
        $this->message = $message;
        $this->payload = $payload;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPaymentRequestId(): int
    {
        return $this->paymentRequestId;
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    public function getStatus(): PaymentStatus
    {
        return PaymentStatus::from($this->status);
    }

    public function getStatusValue(): string
    {
        return $this->status;
    }

    /** Переход статуса; терминальные статусы неизменяемы. */
    public function changeStatus(PaymentStatus $status): void
    {
        $current = $this->getStatus();
        if ($current->isFinal()) {
            throw new InvalidArgumentException(
                'Payment submission is already final (status ' . $current->value . ').',
            );
        }

        $this->status = $status->value;
    }

    /** Установка внешнего id возвратом нового значения (через changeExternalId). */
    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function changeExternalId(?string $externalId): void
    {
        $this->externalId = $externalId;
    }

    public function getExportId(): ?int
    {
        return $this->exportId;
    }

    public function changeExportId(?int $exportId): void
    {
        $this->exportId = $exportId;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function changeMessage(?string $message): void
    {
        $this->message = $message;
    }

    public function getPayload(): ?string
    {
        return $this->payload;
    }

    public function getCreatedBy(): int
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
