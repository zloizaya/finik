<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

use function trim;

#[Entity(table: 'wazzup_channels')]
class WazzupChannel
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $channelId;

    #[Column(type: 'string', length: 32)]
    private string $transport;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $name = null;

    #[Column(type: 'string', length: 32)]
    private string $status;

    #[Column(type: 'text', nullable: true)]
    private ?string $reason = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $rawPayload = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed>|null $rawPayload
     */
    public function __construct(
        string $channelId,
        string $transport = '',
        ?string $name = null,
        string $status = 'unknown',
        ?string $reason = null,
        ?array $rawPayload = null,
    ) {
        $this->channelId = trim($channelId);
        if ($this->channelId === '') {
            throw new \InvalidArgumentException('Wazzup channel id must not be empty.');
        }
        $this->transport = trim($transport);
        $this->name = $name;
        $this->status = trim($status) === '' ? 'unknown' : trim($status);
        $this->reason = $reason;
        $this->rawPayload = $rawPayload;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getChannelId(): string
    {
        return $this->channelId;
    }

    public function getTransport(): string
    {
        return $this->transport;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    /** @return array<array-key, mixed>|null */
    public function getRawPayload(): ?array
    {
        return $this->rawPayload;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @param array<array-key, mixed>|null $rawPayload */
    public function refresh(
        string $transport,
        ?string $name,
        string $status,
        ?string $reason,
        ?array $rawPayload,
    ): void {
        $this->transport = trim($transport);
        $this->name = $name;
        $this->status = trim($status) === '' ? 'unknown' : trim($status);
        $this->reason = $reason;
        $this->rawPayload = $rawPayload;
        $this->updatedAt = new DateTimeImmutable();
    }
}
