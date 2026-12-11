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

namespace App\Module\Crm\Domain\Entity;

use App\Module\Crm\Domain\Enum\CrmEventStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

/**
 * Журнал событий CRM (webhook'ов amoCRM/Битрикс24).
 *
 * Ключ дедупликации — тройка `provider + external_id + event_type`:
 * повторный webhook по той же сделке не обрабатывается второй раз.
 * `status` — строковое представление CrmEventStatus (enum-колонки Cycle
 * в проекте не используются).
 */
#[Entity(table: 'crm_events')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class CrmEvent
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Код провайдера: amocrm|bitrix24. */
    #[Column(type: 'string(20)')]
    private string $provider;

    /** Идентификатор сделки во внешней системе. */
    #[Column(type: 'string(64)')]
    private string $externalId;

    /** deal_won|deal_lost|deal_stage_changed. */
    #[Column(type: 'string(24)')]
    private string $eventType;

    /** received|processed|skipped|failed. */
    #[Column(type: 'string(16)', defaultValue: 'received')]
    private string $status = CrmEventStatus::RECEIVED->value;

    /** Сумма сделки в копейках (для deal_lost/deal_stage_changed — nullable). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $amount = null;

    #[Column(type: 'string(3)', nullable: true)]
    private ?string $currency = null;

    #[Column(type: 'string(500)', nullable: true)]
    private ?string $counterpartyName = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $counterpartyEmail = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $counterpartyPhone = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $counterpartyInn = null;

    /** Контрагент Finik, сопоставленный/созданный при обработке. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    /** Плановый платёж Finik, созданный/обновлённый при обработке. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $scheduledPaymentId = null;

    #[Column(type: 'string(500)', nullable: true)]
    private ?string $dealName = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $closesAt = null;

    /** Пояснение статуса (причина пропуска/ошибки). */
    #[Column(type: 'text', nullable: true)]
    private ?string $message = null;

    /** Исходное тело webhook'а (JSON). */
    #[Column(type: 'text', nullable: true)]
    private ?string $rawPayload = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $provider,
        string $externalId,
        string $eventType,
        ?int $amount = null,
        ?string $currency = null,
        ?string $counterpartyName = null,
        ?string $counterpartyEmail = null,
        ?string $counterpartyPhone = null,
        ?string $counterpartyInn = null,
        ?string $dealName = null,
        ?DateTimeImmutable $closesAt = null,
        ?string $rawPayload = null,
    ) {
        $this->provider = $provider;
        $this->externalId = $externalId;
        $this->eventType = $eventType;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->counterpartyName = $counterpartyName;
        $this->counterpartyEmail = $counterpartyEmail;
        $this->counterpartyPhone = $counterpartyPhone;
        $this->counterpartyInn = $counterpartyInn;
        $this->dealName = $dealName;
        $this->closesAt = $closesAt;
        $this->rawPayload = $rawPayload;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getExternalId(): string
    {
        return $this->externalId;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getCounterpartyName(): ?string
    {
        return $this->counterpartyName;
    }

    public function getCounterpartyEmail(): ?string
    {
        return $this->counterpartyEmail;
    }

    public function getCounterpartyPhone(): ?string
    {
        return $this->counterpartyPhone;
    }

    public function getCounterpartyInn(): ?string
    {
        return $this->counterpartyInn;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function changeCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
    }

    public function getScheduledPaymentId(): ?int
    {
        return $this->scheduledPaymentId;
    }

    public function getDealName(): ?string
    {
        return $this->dealName;
    }

    public function getClosesAt(): ?DateTimeImmutable
    {
        return $this->closesAt;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getRawPayload(): ?string
    {
        return $this->rawPayload;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isProcessed(): bool
    {
        return $this->status === CrmEventStatus::PROCESSED->value;
    }

    public function isSkipped(): bool
    {
        return $this->status === CrmEventStatus::SKIPPED->value;
    }

    public function isFailed(): bool
    {
        return $this->status === CrmEventStatus::FAILED->value;
    }

    public function markProcessed(?int $counterpartyId, ?int $scheduledPaymentId, ?string $message = null): void
    {
        $this->status = CrmEventStatus::PROCESSED->value;
        $this->counterpartyId = $counterpartyId;
        $this->scheduledPaymentId = $scheduledPaymentId;
        $this->message = $message;
    }

    public function markSkipped(string $message): void
    {
        $this->status = CrmEventStatus::SKIPPED->value;
        $this->message = $message;
    }

    public function markFailed(string $message): void
    {
        $this->status = CrmEventStatus::FAILED->value;
        $this->message = $message;
    }
}
