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

namespace App\Module\Uis\Domain\Entity;

use App\Module\Uis\Domain\Enum\UisCallDirection;
use App\Module\Uis\Domain\Enum\UisCallStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function max;
use function trim;

/**
 * Журнал звонков UIS.
 *
 * Строка создаётся/обновляется по внешнему call_session_id. Связи с CRM
 * заполняются матчингом по номеру телефона и остаются nullable.
 */
#[Entity(table: 'uis_call_logs')]
class UisCallLog
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 128)]
    private string $externalCallId;

    #[Column(type: 'string', length: 8)]
    private string $direction;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $fromNumber = null;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $toNumber = null;

    #[Column(type: 'string', length: 32)]
    private string $status;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $startedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $endedAt = null;

    #[Column(type: 'integer')]
    private int $durationSeconds = 0;

    #[Column(type: 'text', nullable: true)]
    private ?string $recordingUrl = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $dealId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $employeeUserId = null;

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
        string $externalCallId,
        UisCallDirection $direction,
        UisCallStatus $status,
        ?string $fromNumber = null,
        ?string $toNumber = null,
        ?DateTimeImmutable $startedAt = null,
        ?DateTimeImmutable $endedAt = null,
        int $durationSeconds = 0,
        ?string $recordingUrl = null,
        ?int $counterpartyId = null,
        ?int $contactId = null,
        ?int $dealId = null,
        ?int $employeeUserId = null,
        ?array $rawPayload = null,
    ) {
        $externalCallId = trim($externalCallId);
        if ($externalCallId === '') {
            throw new InvalidArgumentException('UIS external call id must not be empty.');
        }

        $this->externalCallId = $externalCallId;
        $this->direction = $direction->value;
        $this->status = $status->value;
        $this->fromNumber = $this->nullable($fromNumber);
        $this->toNumber = $this->nullable($toNumber);
        $this->startedAt = $startedAt;
        $this->endedAt = $endedAt;
        $this->durationSeconds = max(0, $durationSeconds);
        $this->recordingUrl = $this->nullable($recordingUrl);
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->dealId = $dealId;
        $this->employeeUserId = $employeeUserId;
        $this->rawPayload = $rawPayload;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExternalCallId(): string
    {
        return $this->externalCallId;
    }

    public function getDirection(): UisCallDirection
    {
        return UisCallDirection::from($this->direction);
    }

    public function getFromNumber(): ?string
    {
        return $this->fromNumber;
    }

    public function getToNumber(): ?string
    {
        return $this->toNumber;
    }

    public function getStatus(): UisCallStatus
    {
        return UisCallStatus::from($this->status);
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): ?DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function getDurationSeconds(): int
    {
        return $this->durationSeconds;
    }

    public function getRecordingUrl(): ?string
    {
        return $this->recordingUrl;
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

    public function getEmployeeUserId(): ?int
    {
        return $this->employeeUserId;
    }

    /**
     * @return array<array-key, mixed>|null
     */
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

    /**
     * @param array<array-key, mixed>|null $rawPayload
     */
    public function refresh(
        UisCallDirection $direction,
        UisCallStatus $status,
        ?string $fromNumber,
        ?string $toNumber,
        ?DateTimeImmutable $startedAt,
        ?DateTimeImmutable $endedAt,
        int $durationSeconds,
        ?string $recordingUrl,
        ?array $rawPayload,
    ): void {
        $this->direction = $direction->value;
        $this->status = $status->value;
        $this->fromNumber = $this->nullable($fromNumber);
        $this->toNumber = $this->nullable($toNumber);
        $this->startedAt = $startedAt ?? $this->startedAt;
        $this->endedAt = $endedAt;
        $this->durationSeconds = max(0, $durationSeconds);
        $this->recordingUrl = $this->nullable($recordingUrl) ?? $this->recordingUrl;
        $this->rawPayload = $rawPayload;
        $this->touch();
    }

    public function linkCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
        $this->touch();
    }

    public function linkContact(?int $contactId): void
    {
        $this->contactId = $contactId;
        $this->touch();
    }

    public function linkDeal(?int $dealId): void
    {
        $this->dealId = $dealId;
        $this->touch();
    }

    public function linkEmployee(?int $employeeUserId): void
    {
        $this->employeeUserId = $employeeUserId;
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
