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

/**
 * Итог обработки события CRM.
 *
 * `accepted` — событие принято к обработке (в т.ч. штатно пропущено);
 * `duplicate` — это повтор уже обработанного webhook'а (ничего не создавалось);
 * `status` — значение CrmEventStatus.
 */
final readonly class CrmProcessResult
{
    public function __construct(
        private bool $accepted,
        private bool $duplicate,
        private ?int $eventId,
        private string $status,
        private ?int $scheduledPaymentId = null,
        private ?int $counterpartyId = null,
        private ?string $message = null,
    ) {
    }

    public static function duplicate(?int $eventId, string $status, ?int $scheduledPaymentId = null, ?int $counterpartyId = null, ?string $message = null): self
    {
        return new self(true, true, $eventId, $status, $scheduledPaymentId, $counterpartyId, $message);
    }

    public static function processed(?int $eventId, ?int $scheduledPaymentId = null, ?int $counterpartyId = null, ?string $message = null): self
    {
        return new self(true, false, $eventId, 'processed', $scheduledPaymentId, $counterpartyId, $message);
    }

    public static function skipped(?int $eventId, string $message, ?int $scheduledPaymentId = null, ?int $counterpartyId = null): self
    {
        return new self(true, false, $eventId, 'skipped', $scheduledPaymentId, $counterpartyId, $message);
    }

    public function isAccepted(): bool
    {
        return $this->accepted;
    }

    public function isDuplicate(): bool
    {
        return $this->duplicate;
    }

    public function getEventId(): ?int
    {
        return $this->eventId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getScheduledPaymentId(): ?int
    {
        return $this->scheduledPaymentId;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    /**
     * @return array{accepted: bool, duplicate: bool, eventId: int|null, status: string, scheduledPaymentId: int|null, counterpartyId: int|null, message: string|null}
     */
    public function toArray(): array
    {
        return [
            'accepted' => $this->accepted,
            'duplicate' => $this->duplicate,
            'eventId' => $this->eventId,
            'status' => $this->status,
            'scheduledPaymentId' => $this->scheduledPaymentId,
            'counterpartyId' => $this->counterpartyId,
            'message' => $this->message,
        ];
    }
}
