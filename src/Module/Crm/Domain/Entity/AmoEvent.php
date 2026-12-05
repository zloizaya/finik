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
 * История изменений amoCRM. Это архив, а не финансовые события Finik
 * (`crm_events`): записи не влияют на платежи и не дедуплицируются по сделке.
 */
#[Entity(table: 'crm_amocrm_events')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoEvent
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'string', length: 64)]
    private string $amoEventId;

    #[Column(type: 'string', length: 64)]
    private string $type;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $entityType = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $entityId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $createdBy = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $amoCreatedAt = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $valueBefore = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $valueAfter = null;

    /** @var array<string, mixed> */
    #[Column(type: 'json', typecast: 'json')]
    private array $rawPayload;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed>|null $valueBefore
     * @param array<array-key, mixed>|null $valueAfter
     * @param array<string, mixed> $rawPayload
     */
    public function __construct(
        string $accountId,
        string $amoEventId,
        string $type,
        array $rawPayload,
        ?string $entityType = null,
        ?int $entityId = null,
        ?int $createdBy = null,
        ?DateTimeImmutable $amoCreatedAt = null,
        ?array $valueBefore = null,
        ?array $valueAfter = null,
    ) {
        $this->accountId = $accountId;
        $this->amoEventId = $amoEventId;
        $this->type = $type;
        $this->rawPayload = $rawPayload;
        $this->entityType = $entityType;
        $this->entityId = $entityId;
        $this->createdBy = $createdBy;
        $this->amoCreatedAt = $amoCreatedAt;
        $this->valueBefore = $valueBefore;
        $this->valueAfter = $valueAfter;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @param array<array-key, mixed>|null $valueBefore
     * @param array<array-key, mixed>|null $valueAfter
     * @param array<string, mixed> $rawPayload
     */
    public function refresh(
        array $rawPayload,
        string $type,
        ?string $entityType,
        ?int $entityId,
        ?int $createdBy,
        ?DateTimeImmutable $amoCreatedAt,
        ?array $valueBefore,
        ?array $valueAfter,
    ): void {
        $this->rawPayload = $rawPayload;
        $this->type = $type;
        $this->entityType = $entityType;
        $this->entityId = $entityId;
        $this->createdBy = $createdBy;
        $this->amoCreatedAt = $amoCreatedAt;
        $this->valueBefore = $valueBefore;
        $this->valueAfter = $valueAfter;
    }
}
