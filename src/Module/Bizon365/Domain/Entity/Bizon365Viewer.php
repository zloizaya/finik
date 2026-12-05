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

namespace App\Module\Bizon365\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Зритель вебинара Bizon365.
 */
#[Entity(table: 'bizon365_viewers')]
class Bizon365Viewer
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $webinarId;

    #[Column(type: 'string', length: 128)]
    private string $externalViewerId;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $email = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $username = null;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $phone = null;

    #[Column(type: 'integer')]
    private int $viewDurationSeconds = 0;

    #[Column(type: 'boolean')]
    private bool $finished = false;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $utmSource = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $utmMedium = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $utmCampaign = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $utmContent = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $utmTerm = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    /** @var array<string, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $rawData = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $syncedAt;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $webinarId,
        string $externalViewerId,
        ?string $email = null,
        ?string $username = null,
        ?string $phone = null,
        int $viewDurationSeconds = 0,
        bool $finished = false,
    ) {
        $externalViewerId = trim($externalViewerId);
        if ($webinarId <= 0 || $externalViewerId === '') {
            throw new InvalidArgumentException('Bizon365 viewer must have webinar id and external id.');
        }

        $this->webinarId = $webinarId;
        $this->externalViewerId = $externalViewerId;
        $this->email = $this->nullable($email);
        $this->username = $this->nullable($username);
        $this->phone = $this->nullable($phone);
        $this->viewDurationSeconds = max(0, $viewDurationSeconds);
        $this->finished = $finished;
        $this->syncedAt = new DateTimeImmutable();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWebinarId(): int
    {
        return $this->webinarId;
    }

    public function getExternalViewerId(): string
    {
        return $this->externalViewerId;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getViewDurationSeconds(): int
    {
        return $this->viewDurationSeconds;
    }

    public function isFinished(): bool
    {
        return $this->finished;
    }

    public function getUtmSource(): ?string
    {
        return $this->utmSource;
    }

    public function getUtmMedium(): ?string
    {
        return $this->utmMedium;
    }

    public function getUtmCampaign(): ?string
    {
        return $this->utmCampaign;
    }

    public function getUtmContent(): ?string
    {
        return $this->utmContent;
    }

    public function getUtmTerm(): ?string
    {
        return $this->utmTerm;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getContactId(): ?int
    {
        return $this->contactId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRawData(): ?array
    {
        return $this->rawData;
    }

    public function getSyncedAt(): DateTimeImmutable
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
     * @param array<string, string|null> $utm
     */
    public function refresh(
        ?string $email,
        ?string $username,
        ?string $phone,
        int $viewDurationSeconds,
        bool $finished,
        array $utm,
        ?array $rawData,
        DateTimeImmutable $syncedAt,
    ): void {
        $this->email = $this->nullable($email);
        $this->username = $this->nullable($username);
        $this->phone = $this->nullable($phone);
        $this->viewDurationSeconds = max(0, $viewDurationSeconds);
        $this->finished = $finished;
        $this->utmSource = $this->nullable($utm['source'] ?? null);
        $this->utmMedium = $this->nullable($utm['medium'] ?? null);
        $this->utmCampaign = $this->nullable($utm['campaign'] ?? null);
        $this->utmContent = $this->nullable($utm['content'] ?? null);
        $this->utmTerm = $this->nullable($utm['term'] ?? null);
        $this->rawData = $rawData;
        $this->syncedAt = $syncedAt;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function linkCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function linkContact(?int $contactId): void
    {
        $this->contactId = $contactId;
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
