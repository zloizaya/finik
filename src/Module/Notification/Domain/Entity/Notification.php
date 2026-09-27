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

namespace App\Module\Notification\Domain\Entity;

use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Enum\NotificationStatus;
use App\Shared\Domain\Json\JsonCodec;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

/**
 * Уведомление: очередь доставки + запись in-app inbox.
 *
 * `userId === null` — broadcast (правило без явных получателей, письмо
 * отправляется на общий адрес из настроек, в inbox такая запись не видна).
 */
#[Entity(table: 'notifications')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class Notification
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** null = broadcast (все аутентифицированные). */
    #[Column(type: 'integer', nullable: true)]
    private ?int $userId = null;

    #[Column(type: 'string(32)')]
    private string $channel = NotificationChannel::IN_APP->value;

    /** Имя бизнес-события (NotificationEvent) либо null для ручного. */
    #[Column(type: 'string(64)', nullable: true)]
    private ?string $event = null;

    #[Column(type: 'string(255)')]
    private string $subject;

    #[Column(type: 'text')]
    private string $body;

    #[Column(type: 'string(16)')]
    private string $status = NotificationStatus::PENDING->value;

    /** Адрес доставки канала (email/chat_id/url); null для in_app. */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $recipient = null;

    /** Ключ подавления дублей: событие+объект+правило. */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $dedupeKey = null;

    /** Контекст события (JSON-строка). */
    #[Column(type: 'text', nullable: true)]
    private ?string $payload = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $error = null;

    /** Для in_app: отметка прочтения в интерфейсе. */
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $readAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $sentAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $subject,
        string $body,
        ?int $userId = null,
        NotificationChannel $channel = NotificationChannel::IN_APP,
        ?string $event = null,
        ?string $recipient = null,
        ?string $dedupeKey = null,
        ?array $payload = null,
    ) {
        $this->subject = $subject;
        $this->body = $body;
        $this->userId = $userId;
        $this->channel = $channel->value;
        $this->event = $event;
        $this->recipient = $recipient;
        $this->dedupeKey = $dedupeKey;
        $this->payload = $payload === null ? null : JsonCodec::encode($payload);
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function getChannel(): NotificationChannel
    {
        return NotificationChannel::from($this->channel);
    }

    public function getEvent(): ?string
    {
        return $this->event;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getStatus(): NotificationStatus
    {
        return NotificationStatus::from($this->status);
    }

    public function getRecipient(): ?string
    {
        return $this->recipient;
    }

    public function getDedupeKey(): ?string
    {
        return $this->dedupeKey;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getPayload(): ?array
    {
        if ($this->payload === null) {
            return null;
        }

        return JsonCodec::decode($this->payload);
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function isRead(): bool
    {
        return $this->readAt !== null;
    }

    public function getReadAt(): ?DateTimeImmutable
    {
        return $this->readAt;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function markSent(): void
    {
        $this->status = NotificationStatus::SENT->value;
        $this->sentAt = new DateTimeImmutable();
        $this->error = null;
    }

    public function markFailed(string $error): void
    {
        $this->status = NotificationStatus::FAILED->value;
        $this->error = $error;
    }

    public function markPending(): void
    {
        $this->status = NotificationStatus::PENDING->value;
        $this->error = null;
    }

    public function markRead(): void
    {
        $this->readAt = new DateTimeImmutable();
    }
}
