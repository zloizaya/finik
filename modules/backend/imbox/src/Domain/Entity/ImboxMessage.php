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

namespace App\Module\Imbox\Domain\Entity;

use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\Enum\MessageSenderType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

use function trim;

#[Entity(table: 'imbox_messages')]
class ImboxMessage
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $conversationId;

    #[Column(type: 'string', length: 128)]
    private string $externalMessageId;

    #[Column(type: 'string', length: 8)]
    private string $direction;

    #[Column(type: 'string', length: 16)]
    private string $senderType;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $senderName = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $senderAvatarUrl = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $text = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $mediaUrl = null;

    #[Column(type: 'string', length: 16, nullable: true)]
    private ?string $mediaType = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $mediaMetadata = null;

    #[Column(type: 'string', length: 16, nullable: true)]
    private ?string $deliveryStatus = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $readAt = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $rawPayload = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed>|null $mediaMetadata
     * @param array<array-key, mixed>|null $rawPayload
     */
    public function __construct(
        int $conversationId,
        string $externalMessageId,
        MessageDirection $direction,
        MessageSenderType $senderType,
        ?string $text = null,
        ?string $senderName = null,
        ?string $senderAvatarUrl = null,
        ?string $mediaUrl = null,
        ?string $mediaType = null,
        ?array $mediaMetadata = null,
        ?string $deliveryStatus = null,
        ?DateTimeImmutable $createdAt = null,
        ?DateTimeImmutable $readAt = null,
        ?array $rawPayload = null,
    ) {
        $this->conversationId = $conversationId;
        $this->externalMessageId = trim($externalMessageId);
        if ($this->externalMessageId === '') {
            throw new \InvalidArgumentException('External message id must not be empty.');
        }

        $this->direction = $direction->value;
        $this->senderType = $senderType->value;
        $this->text = $text;
        $this->senderName = $senderName;
        $this->senderAvatarUrl = $senderAvatarUrl;
        $this->mediaUrl = $mediaUrl;
        $this->mediaType = $mediaType;
        $this->mediaMetadata = $mediaMetadata;
        $this->deliveryStatus = $deliveryStatus;
        $this->createdAt = $createdAt ?? new DateTimeImmutable();
        $this->readAt = $readAt;
        $this->rawPayload = $rawPayload;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConversationId(): int
    {
        return $this->conversationId;
    }

    public function getExternalMessageId(): string
    {
        return $this->externalMessageId;
    }

    public function getDirection(): MessageDirection
    {
        return MessageDirection::from($this->direction);
    }

    public function getSenderType(): MessageSenderType
    {
        return MessageSenderType::from($this->senderType);
    }

    public function getSenderName(): ?string
    {
        return $this->senderName;
    }

    public function getSenderAvatarUrl(): ?string
    {
        return $this->senderAvatarUrl;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function getMediaUrl(): ?string
    {
        return $this->mediaUrl;
    }

    public function getMediaType(): ?string
    {
        return $this->mediaType;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getMediaMetadata(): ?array
    {
        return $this->mediaMetadata;
    }

    public function getDeliveryStatus(): ?string
    {
        return $this->deliveryStatus;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReadAt(): ?DateTimeImmutable
    {
        return $this->readAt;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getRawPayload(): ?array
    {
        return $this->rawPayload;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeDeliveryStatus(string $status): void
    {
        $status = trim($status);
        if ($status === '' || $this->deliveryStatus === $status) {
            return;
        }
        $this->deliveryStatus = $status;
        $this->touch();
    }

    public function markRead(): void
    {
        if ($this->readAt !== null) {
            return;
        }

        $this->readAt = new DateTimeImmutable();
        $this->touch();
    }

    /**
     * @param array<array-key, mixed>|null $mediaMetadata
     * @param array<array-key, mixed>|null $rawPayload
     */
    public function refresh(
        MessageDirection $direction,
        MessageSenderType $senderType,
        ?string $text,
        ?string $senderName,
        ?string $senderAvatarUrl,
        ?string $mediaUrl,
        ?string $mediaType,
        ?array $mediaMetadata,
        ?string $deliveryStatus,
        DateTimeImmutable $createdAt,
        ?array $rawPayload,
    ): void {
        $this->direction = $direction->value;
        $this->senderType = $senderType->value;
        $this->text = $text;
        $this->senderName = $senderName;
        $this->senderAvatarUrl = $senderAvatarUrl;
        $this->mediaUrl = $mediaUrl;
        $this->mediaType = $mediaType;
        $this->mediaMetadata = $mediaMetadata;
        $this->deliveryStatus = $deliveryStatus;
        $this->createdAt = $createdAt;
        $this->rawPayload = $rawPayload;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
