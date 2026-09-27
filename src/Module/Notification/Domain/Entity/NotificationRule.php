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
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Shared\Domain\Json\JsonCodec;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Правило уведомления: на бизнес-событие создаёт уведомление в указанном
 * канале для указанных получателей.
 *
 * `conditions` — произвольный JSON-объект фильтров события (например
 * `{"walletId": 1, "minAmount": 10000}`); проверяется слушателем событий.
 * `recipients` — массив email/chat_id; пустой список = broadcast (in_app всем
 * аутентифицированным, письмо — на общий адрес из настроек).
 */
#[Entity(table: 'notification_rules')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class NotificationRule
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(128)')]
    private string $name;

    #[Column(type: 'string(64)')]
    private string $event;

    #[Column(type: 'text', nullable: true)]
    private ?string $conditions = null;

    #[Column(type: 'string(32)')]
    private string $channel = NotificationChannel::IN_APP->value;

    #[Column(type: 'text', nullable: true)]
    private ?string $recipients = null;

    /** Тема письма с плейсхолдерами вида {percent}; null = заголовок события. */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $subject = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed> $conditions
     * @param list<string> $recipients
     */
    public function __construct(
        string $name,
        NotificationEvent $event,
        NotificationChannel $channel = NotificationChannel::IN_APP,
        array $conditions = [],
        array $recipients = [],
        ?string $subject = null,
        bool $isActive = true,
    ) {
        $this->name = $name;
        $this->event = $event->value;
        $this->channel = $channel->value;
        $this->conditions = JsonCodec::encode($conditions);
        $this->recipients = JsonCodec::encode($recipients);
        $this->subject = $subject;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function getEvent(): NotificationEvent
    {
        return NotificationEvent::from($this->event);
    }

    public function getChannel(): NotificationChannel
    {
        return NotificationChannel::from($this->channel);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getConditions(): array
    {
        if ($this->conditions === null) {
            return [];
        }

        return JsonCodec::decode($this->conditions);
    }

    /**
     * @return list<string>
     */
    public function getRecipients(): array
    {
        if ($this->recipients === null) {
            return [];
        }

        $decoded = JsonCodec::decode($this->recipients);

        return array_values(array_map(strval(...), $decoded));
    }

    public function getSubjectTemplate(): ?string
    {
        return $this->subject;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }

    /**
     * @param array<array-key, mixed> $conditions
     * @param list<string> $recipients
     */
    public function change(
        NotificationEvent $event,
        NotificationChannel $channel,
        array $conditions,
        array $recipients,
        ?string $subject,
        bool $isActive,
    ): void {
        $this->event = $event->value;
        $this->channel = $channel->value;
        $this->conditions = JsonCodec::encode($conditions);
        $this->recipients = JsonCodec::encode($recipients);
        $this->subject = $subject;
        $this->isActive = $isActive;
    }
}
