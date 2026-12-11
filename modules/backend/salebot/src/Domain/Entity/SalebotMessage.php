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

use App\Module\Salebot\Domain\Enum\SalebotMessageDirection;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'salebot_messages')]
class SalebotMessage
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $clientId;

    #[Column(type: 'string', length: 16)]
    private string $direction;

    #[Column(type: 'text', nullable: true)]
    private ?string $text = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $attachments = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $sentAt;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $externalMessageId = null;

    #[Column(type: 'boolean', nullable: true)]
    private ?bool $delivered = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $errorMessage = null;

    #[Column(type: 'string', length: 191, nullable: true)]
    private ?string $dedupeKey = null;

    /** @var array<string, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $rawPayload = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    /**
     * @param array<array-key, mixed>|null $attachments
     * @param array<string, mixed>|null $rawPayload
     */
    public function __construct(
        int $clientId,
        SalebotMessageDirection $direction,
        ?string $text,
        DateTimeImmutable $sentAt,
        ?string $externalMessageId = null,
        ?bool $delivered = null,
        ?string $errorMessage = null,
        ?string $dedupeKey = null,
        ?array $attachments = null,
        ?array $rawPayload = null,
    ) {
        $this->clientId = $clientId;
        $this->direction = $direction->value;
        $this->text = $text;
        $this->sentAt = $sentAt;
        $this->externalMessageId = $externalMessageId;
        $this->delivered = $delivered;
        $this->errorMessage = $errorMessage;
        $this->dedupeKey = $dedupeKey;
        $this->attachments = $attachments;
        $this->rawPayload = $rawPayload;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClientId(): int
    {
        return $this->clientId;
    }

    public function getDirection(): SalebotMessageDirection
    {
        return SalebotMessageDirection::from($this->direction);
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getAttachments(): ?array
    {
        return $this->attachments;
    }

    public function getSentAt(): DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getExternalMessageId(): ?string
    {
        return $this->externalMessageId;
    }

    public function getDelivered(): ?bool
    {
        return $this->delivered;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function getDedupeKey(): ?string
    {
        return $this->dedupeKey;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRawPayload(): ?array
    {
        return $this->rawPayload;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
