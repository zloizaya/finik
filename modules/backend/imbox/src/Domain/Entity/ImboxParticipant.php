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

use App\Module\Imbox\Domain\Enum\ImboxParticipantType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

use function trim;

#[Entity(table: 'imbox_conversation_participants')]
class ImboxParticipant
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $conversationId;

    #[Column(type: 'string', length: 16)]
    private string $participantType;

    #[Column(type: 'string', length: 128)]
    private string $externalParticipantId;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $name = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $avatarUrl = null;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $phone = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $email = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $userId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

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
        int $conversationId,
        ImboxParticipantType $participantType,
        string $externalParticipantId,
        ?string $name = null,
        ?string $avatarUrl = null,
        ?string $phone = null,
        ?string $email = null,
        ?int $userId = null,
        ?int $contactId = null,
        ?array $rawData = null,
    ) {
        $this->conversationId = $conversationId;
        $this->participantType = $participantType->value;
        $this->externalParticipantId = trim($externalParticipantId);
        if ($this->externalParticipantId === '') {
            throw new \InvalidArgumentException('External participant id must not be empty.');
        }

        $this->name = $name;
        $this->avatarUrl = $avatarUrl;
        $this->phone = $phone;
        $this->email = $email;
        $this->userId = $userId;
        $this->contactId = $contactId;
        $this->rawData = $rawData;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConversationId(): int
    {
        return $this->conversationId;
    }

    public function getParticipantType(): ImboxParticipantType
    {
        return ImboxParticipantType::from($this->participantType);
    }

    public function getExternalParticipantId(): string
    {
        return $this->externalParticipantId;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getAvatarUrl(): ?string
    {
        return $this->avatarUrl;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function getContactId(): ?int
    {
        return $this->contactId;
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

    public function linkUser(int $userId): void
    {
        $this->userId = $userId;
        $this->touch();
    }

    public function linkContact(int $contactId): void
    {
        $this->contactId = $contactId;
        $this->touch();
    }

    /**
     * @param array<array-key, mixed>|null $rawData
     */
    public function refresh(
        ImboxParticipantType $participantType,
        ?string $name,
        ?string $avatarUrl,
        ?string $phone,
        ?string $email,
        ?int $userId,
        ?int $contactId,
        ?array $rawData,
    ): void {
        $this->participantType = $participantType->value;
        $this->name = $name;
        $this->avatarUrl = $avatarUrl;
        $this->phone = $phone;
        $this->email = $email;
        $this->userId = $userId;
        $this->contactId = $contactId;
        $this->rawData = $rawData;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
