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

namespace App\Module\Salebot\Domain\Entity;

use App\Module\Salebot\Domain\Enum\SalebotEventStatus;
use App\Module\Salebot\Domain\Enum\SalebotEventType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'salebot_events')]
class SalebotEvent
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $eventType;

    #[Column(type: 'string', length: 191)]
    private string $dedupeKey;

    /** @var array<string, mixed> */
    #[Column(type: 'json', typecast: 'json')]
    private array $payload;

    #[Column(type: 'string', length: 16)]
    private string $status = 'received';

    #[Column(type: 'text', nullable: true)]
    private ?string $lastError = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $processedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(SalebotEventType $eventType, string $dedupeKey, array $payload)
    {
        $this->eventType = $eventType->value;
        $this->dedupeKey = $dedupeKey;
        $this->payload = $payload;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEventType(): SalebotEventType
    {
        return SalebotEventType::fromPayload($this->eventType);
    }

    public function getDedupeKey(): string
    {
        return $this->dedupeKey;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getStatus(): SalebotEventStatus
    {
        return SalebotEventStatus::from($this->status);
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getProcessedAt(): ?DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function markProcessed(): void
    {
        $this->status = SalebotEventStatus::PROCESSED->value;
        $this->processedAt = new DateTimeImmutable();
        $this->lastError = null;
    }

    public function markSkipped(?string $reason = null): void
    {
        $this->status = SalebotEventStatus::SKIPPED->value;
        $this->processedAt = new DateTimeImmutable();
        $this->lastError = $reason;
    }

    public function markFailed(string $error): void
    {
        $this->status = SalebotEventStatus::FAILED->value;
        $this->processedAt = new DateTimeImmutable();
        $this->lastError = $error;
    }
}
