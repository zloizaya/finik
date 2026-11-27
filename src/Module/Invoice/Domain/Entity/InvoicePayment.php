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

use App\Module\Invoice\Domain\Enum\InvoicePaymentSource;
use App\Module\Invoice\Domain\Enum\InvoicePaymentStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/** Связка счёт ↔ платёж (Transaction). */
#[Entity(table: 'invoice_payments')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class InvoicePayment
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $invoiceId;

    #[Column(type: 'bigInteger')]
    private int $transactionId;

    /** Сумма платежа в копейках. */
    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'date')]
    private DateTimeImmutable $paidAt;

    /** Источник: invoice / deal / bank. */
    #[Column(type: 'string')]
    private string $source;

    /** Способ проведения: manual или код провайдера. */
    #[Column(type: 'string')]
    private string $method;

    /** Статус: completed / reversed / failed. */
    #[Column(type: 'string')]
    private string $status;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $invoiceId,
        int $transactionId,
        int $amount,
        DateTimeImmutable $paidAt,
        ?string $source = null,
        ?string $method = null,
        ?string $status = null,
    ) {
        $this->invoiceId = $invoiceId;
        $this->transactionId = $transactionId;
        $this->amount = $amount;
        $this->paidAt = $paidAt;
        $this->source = InvoicePaymentSource::from(
            $source ?? InvoicePaymentSource::Invoice->value,
        )->value;
        $this->method = $method !== null && $method !== '' ? $method : 'manual';
        $this->status = InvoicePaymentStatus::from(
            $status ?? InvoicePaymentStatus::Completed->value,
        )->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInvoiceId(): int
    {
        return $this->invoiceId;
    }

    public function getTransactionId(): int
    {
        return $this->transactionId;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getPaidAt(): DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }
}