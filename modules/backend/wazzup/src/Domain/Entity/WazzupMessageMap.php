<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'wazzup_message_map')]
class WazzupMessageMap
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $wazzupMessageId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $imboxMessageId = null;

    #[Column(type: 'string', length: 128)]
    private string $chatId;

    #[Column(type: 'string', length: 32)]
    private string $chatType;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $channelId = null;

    #[Column(type: 'string', length: 128, nullable: true)]
    private ?string $crmMessageId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $chatId,
        string $chatType,
        ?string $channelId = null,
        ?string $crmMessageId = null,
        ?string $wazzupMessageId = null,
        ?int $imboxMessageId = null,
    ) {
        $this->chatId = $chatId;
        $this->chatType = $chatType;
        $this->channelId = $channelId;
        $this->crmMessageId = $crmMessageId;
        $this->wazzupMessageId = $wazzupMessageId;
        $this->imboxMessageId = $imboxMessageId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWazzupMessageId(): ?string
    {
        return $this->wazzupMessageId;
    }

    public function getImboxMessageId(): ?int
    {
        return $this->imboxMessageId;
    }

    public function getChatId(): string
    {
        return $this->chatId;
    }

    public function getChatType(): string
    {
        return $this->chatType;
    }

    public function getChannelId(): ?string
    {
        return $this->channelId;
    }

    public function getCrmMessageId(): ?string
    {
        return $this->crmMessageId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function linkImboxMessage(int $imboxMessageId): void
    {
        $this->imboxMessageId = $imboxMessageId;
    }

    public function linkWazzupMessage(string $wazzupMessageId): void
    {
        $this->wazzupMessageId = $wazzupMessageId;
    }
}
