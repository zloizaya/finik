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

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Клиент Salebot, синхронизированный с CRM Finik.
 *
 * Связь с контрагентом/контактом/сделкой хранится здесь, а не в CRM-таблицах:
 * один клиент мессенджера может быть привязан к существующей карточке.
 */
#[Entity(table: 'salebot_clients')]
class SalebotClient
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $externalClientId;

    #[Column(type: 'string', length: 128, nullable: true)]
    private ?string $platformId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $clientType = null;

    #[Column(type: 'string', length: 128, nullable: true)]
    private ?string $groupId = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $name = null;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $phone = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $email = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $dealId = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $currentFunnelStage = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $lastMessageAt = null;

    /** @var array<string, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $rawData = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $syncedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<string, mixed>|null $rawData
     */
    public function __construct(
        string $externalClientId,
        ?string $platformId = null,
        ?int $clientType = null,
        ?string $groupId = null,
        ?string $name = null,
        ?string $phone = null,
        ?string $email = null,
        ?array $rawData = null,
    ) {
        $externalClientId = trim($externalClientId);
        if ($externalClientId === '') {
            throw new InvalidArgumentException('Salebot client id must not be empty.');
        }

        $this->externalClientId = $externalClientId;
        $this->platformId = $this->nullable($platformId);
        $this->clientType = $clientType;
        $this->groupId = $this->nullable($groupId);
        $this->name = $this->nullable($name);
        $this->phone = $this->nullable($phone);
        $this->email = $this->nullable($email);
        $this->rawData = $rawData;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExternalClientId(): string
    {
        return $this->externalClientId;
    }

    public function getPlatformId(): ?string
    {
        return $this->platformId;
    }

    public function getClientType(): ?int
    {
        return $this->clientType;
    }

    public function getGroupId(): ?string
    {
        return $this->groupId;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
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

    public function getCurrentFunnelStage(): ?string
    {
        return $this->currentFunnelStage;
    }

    public function getLastMessageAt(): ?DateTimeImmutable
    {
        return $this->lastMessageAt;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRawData(): ?array
    {
        return $this->rawData;
    }

    public function getSyncedAt(): ?DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param array<string, mixed>|null $rawData
     */
    public function refreshProfile(
        ?string $platformId,
        ?int $clientType,
        ?string $groupId,
        ?string $name,
        ?string $phone,
        ?string $email,
        ?array $rawData,
        ?DateTimeImmutable $syncedAt = null,
    ): void {
        $this->platformId = $this->nullable($platformId);
        $this->clientType = $clientType;
        $this->groupId = $this->nullable($groupId);
        $this->name = $this->nullable($name);
        $this->phone = $this->nullable($phone);
        $this->email = $this->nullable($email);
        if ($rawData !== null) {
            $this->rawData = $rawData;
        }
        $this->syncedAt = $syncedAt ?? new DateTimeImmutable();
        $this->touch();
    }

    public function changeStage(?string $stage): void
    {
        $this->currentFunnelStage = $this->nullable($stage);
        $this->touch();
    }

    public function linkCrm(?int $counterpartyId, ?int $contactId, ?int $dealId = null): void
    {
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->dealId = $dealId;
        $this->touch();
    }

    public function linkDeal(?int $dealId): void
    {
        $this->dealId = $dealId;
        $this->touch();
    }

    public function markMessageAt(DateTimeImmutable $sentAt): void
    {
        if ($this->lastMessageAt === null || $sentAt > $this->lastMessageAt) {
            $this->lastMessageAt = $sentAt;
        }
        $this->touch();
    }

    /** @param array<string, mixed> $rawData */
    public function changeRawData(array $rawData): void
    {
        $this->rawData = $rawData;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private function nullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
