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

namespace App\Module\Crm\Domain\ValueObject;

use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use DateTimeImmutable;

/**
 * Нормализованное событие сделки, извлечённое провайдером из тела webhook'а.
 *
 * Провайдеры (amoCRM/Битрикс24) приводят свои «сырые» payload'ы к этой форме,
 * поэтому процессор не знает о различиях форматов. Сумма — в копейках
 * (nullable: для `deal_lost`/`deal_stage_changed` сумма необязательна).
 */
final readonly class CrmWebhookEvent
{
    /**
     * @param array<string, mixed> $rawPayload исходное тело webhook'а (для аудита)
     */
    public function __construct(
        private CrmProvider $provider,
        private CrmEventType $type,
        private string $externalId,
        private ?int $amount,
        private string $currency,
        private ?string $counterpartyName,
        private ?string $counterpartyEmail,
        private ?string $counterpartyPhone,
        private ?string $counterpartyInn,
        private ?string $dealName,
        private ?DateTimeImmutable $closesAt,
        private array $rawPayload = [],
    ) {
    }

    public function getProvider(): CrmProvider
    {
        return $this->provider;
    }

    public function getType(): CrmEventType
    {
        return $this->type;
    }

    public function getExternalId(): string
    {
        return $this->externalId;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function getCurrency(): string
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

    public function getDealName(): ?string
    {
        return $this->dealName;
    }

    public function getClosesAt(): ?DateTimeImmutable
    {
        return $this->closesAt;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRawPayload(): array
    {
        return $this->rawPayload;
    }
}
