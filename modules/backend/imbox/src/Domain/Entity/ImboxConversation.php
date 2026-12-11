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

use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxChannel;
use App\Module\Imbox\Domain\Enum\ImboxLinkEntityType;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\ValueObject\ConversationPreview;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

use function mb_substr;
use function trim;

#[Entity(table: 'imbox_conversations')]
class ImboxConversation
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 16)]
    private string $provider;

    #[Column(type: 'string', length: 16)]
    private string $channel;

    #[Column(type: 'string', length: 128)]
    private string $externalConversationId;

    #[Column(type: 'string', length: 24)]
    private string $status;

    #[Column(type: 'string', length: 512)]
    private string $subject;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $lastMessageAt = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $lastMessagePreview = null;

    #[Column(type: 'integer')]
    private int $unreadCount = 0;

    #[Column(type: 'boolean')]
    private bool $isFavorite = false;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $dealId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $responsibleUserId = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $rawData = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed>|null $rawData
     */
    public function __construct(
        string $provider,
        string $channel,
        string $externalConversationId,
        string $status = ConversationStatus::OPEN->value,
        string $subject = '',
        ?DateTimeImmutable $lastMessageAt = null,
        ?string $lastMessagePreview = null,
        int $unreadCount = 0,
        bool $isFavorite = false,
        ?int $counterpartyId = null,
        ?int $contactId = null,
        ?int $dealId = null,
        ?int $responsibleUserId = null,
        ?array $rawData = null,
    ) {
        $this->provider = ImboxProvider::fromApi($provider)->value;
        $this->channel = ImboxChannel::fromApi($channel)->value;
        $this->externalConversationId = trim($externalConversationId);
        if ($this->externalConversationId === '') {
            throw new \InvalidArgumentException('External conversation id must not be empty.');
        }

        $this->status = ConversationStatus::fromApi($status)->value;
        $this->subject = trim($subject);
        $this->lastMessageAt = $lastMessageAt;
        $this->lastMessagePreview = $lastMessagePreview;
        $this->unreadCount = max(0, $unreadCount);
        $this->isFavorite = $isFavorite;
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->dealId = $dealId;
        $this->responsibleUserId = $responsibleUserId;
        $this->rawData = $rawData;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProvider(): ImboxProvider
    {
        return ImboxProvider::from($this->provider);
    }

    public function getChannel(): ImboxChannel
    {
        return ImboxChannel::from($this->channel);
    }

    public function getExternalConversationId(): string
    {
        return $this->externalConversationId;
    }

    public function getStatus(): ConversationStatus
    {
        return ConversationStatus::from($this->status);
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getLastMessageAt(): ?DateTimeImmutable
    {
        return $this->lastMessageAt;
    }

    public function getLastMessagePreview(): ?string
    {
        return $this->lastMessagePreview;
    }

    public function getUnreadCount(): int
    {
        return $this->unreadCount;
    }

    public function isFavorite(): bool
    {
        return $this->isFavorite;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getContactId(): ?int
    {
        return $this->contactId;
    }

    public function getDealId(): ?int
    {
        return $this->dealId;
    }

    public function getResponsibleUserId(): ?int
    {
        return $this->responsibleUserId;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getRawData(): ?array
    {
        return $this->rawData;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getPreview(): ConversationPreview
    {
        if ($this->lastMessageAt === null) {
            return ConversationPreview::empty();
        }

        return new ConversationPreview(
            $this->lastMessageAt,
            (string) $this->lastMessagePreview,
            $this->unreadCount,
            true,
        );
    }

    public function changeStatus(ConversationStatus $status): void
    {
        $this->status = $status->value;
        $this->touch();
    }

    public function changeSubject(string $subject): void
    {
        $this->subject = trim($subject);
        $this->touch();
    }

    public function markFavorite(bool $isFavorite): void
    {
        $this->isFavorite = $isFavorite;
        $this->touch();
    }

    public function markRead(): void
    {
        if ($this->unreadCount === 0) {
            return;
        }

        $this->unreadCount = 0;
        $this->touch();
    }

    public function applyMessage(MessageDirection $direction, string $preview, DateTimeImmutable $at): void
    {
        $text = trim($preview);
        $this->lastMessagePreview = mb_substr($text, 0, 500);
        $this->lastMessageAt = $at;

        if ($direction === MessageDirection::INCOMING) {
            ++$this->unreadCount;
            $this->status = ConversationStatus::NEEDS_REPLY->value;
        } else {
            $this->unreadCount = 0;
            $this->status = ConversationStatus::NO_REPLY_NEEDED->value;
        }

        $this->touch();
    }

    public function linkCounterparty(int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
        $this->touch();
    }

    public function linkContact(int $contactId): void
    {
        $this->contactId = $contactId;
        $this->touch();
    }

    public function linkDeal(int $dealId): void
    {
        $this->dealId = $dealId;
        $this->touch();
    }

    public function unlink(ImboxLinkEntityType $type): void
    {
        match ($type) {
            ImboxLinkEntityType::DEAL => $this->dealId = null,
            ImboxLinkEntityType::CONTACT => $this->contactId = null,
            ImboxLinkEntityType::COUNTERPARTY => $this->counterpartyId = null,
        };
        $this->touch();
    }

    public function changeResponsibleUser(?int $userId): void
    {
        $this->responsibleUserId = $userId;
        $this->touch();
    }

    /**
     * @param array<array-key, mixed>|null $rawData
     */
    public function refresh(
        ImboxChannel $channel,
        string $subject,
        ?DateTimeImmutable $lastMessageAt,
        ?string $lastMessagePreview,
        ?int $counterpartyId,
        ?int $contactId,
        ?int $dealId,
        ?int $responsibleUserId,
        ?array $rawData,
    ): void {
        $this->channel = $channel->value;
        $this->subject = trim($subject);
        $this->lastMessageAt = $lastMessageAt;
        $this->lastMessagePreview = $lastMessagePreview;
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->dealId = $dealId;
        $this->responsibleUserId = $responsibleUserId;
        $this->rawData = $rawData;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
