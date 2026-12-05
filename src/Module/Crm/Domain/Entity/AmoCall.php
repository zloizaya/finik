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

namespace App\Module\Crm\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Метаданные звонка amoCRM. Запись разговора (если доступна) хранится
 * отдельно и ссылка на неё остаётся в `link`.
 */
#[Entity(table: 'crm_calls')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoCall
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'string', length: 64)]
    private string $amoCallId;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $entityType = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $entityId = null;

    #[Column(type: 'string', length: 16, nullable: true)]
    private ?string $direction = null;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $phone = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $duration = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $source = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $callResult = null;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $callStatus = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $responsibleUserId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $createdBy = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $amoCreatedAt = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $link = null;

    /** @var array<string, mixed> */
    #[Column(type: 'json', typecast: 'json')]
    private array $rawPayload;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<string, mixed> $rawPayload
     */
    public function __construct(
        string $accountId,
        string $amoCallId,
        array $rawPayload,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $direction = null,
        ?string $phone = null,
        ?int $duration = null,
        ?string $source = null,
        ?string $callResult = null,
        ?string $callStatus = null,
        ?int $responsibleUserId = null,
        ?int $createdBy = null,
        ?DateTimeImmutable $amoCreatedAt = null,
        ?string $link = null,
    ) {
        $this->accountId = $accountId;
        $this->amoCallId = $amoCallId;
        $this->rawPayload = $rawPayload;
        $this->entityType = $entityType;
        $this->entityId = $entityId;
        $this->direction = $direction;
        $this->phone = $phone;
        $this->duration = $duration;
        $this->source = $source;
        $this->callResult = $callResult;
        $this->callStatus = $callStatus;
        $this->responsibleUserId = $responsibleUserId;
        $this->createdBy = $createdBy;
        $this->amoCreatedAt = $amoCreatedAt;
        $this->link = $link;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAmoCallId(): string
    {
        return $this->amoCallId;
    }

    /**
     * @param array<string, mixed> $rawPayload
     */
    public function refresh(
        array $rawPayload,
        ?string $entityType,
        ?int $entityId,
        ?string $direction,
        ?string $phone,
        ?int $duration,
        ?string $source,
        ?string $callResult,
        ?string $callStatus,
        ?int $responsibleUserId,
        ?int $createdBy,
        ?DateTimeImmutable $amoCreatedAt,
        ?string $link,
    ): void {
        $this->rawPayload = $rawPayload;
        $this->entityType = $entityType;
        $this->entityId = $entityId;
        $this->direction = $direction;
        $this->phone = $phone;
        $this->duration = $duration;
        $this->source = $source;
        $this->callResult = $callResult;
        $this->callStatus = $callStatus;
        $this->responsibleUserId = $responsibleUserId;
        $this->createdBy = $createdBy;
        $this->amoCreatedAt = $amoCreatedAt;
        $this->link = $link;
    }
}
