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
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Связь сущности Finik с сущностью amoCRM. Уникальна в обе стороны:
 * повторный импорт не создаёт дублей.
 */
#[Entity(table: 'crm_entity_mappings')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoEntityMapping
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 20)]
    private string $provider = 'amocrm';

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'string', length: 32)]
    private string $finikEntityType;

    #[Column(type: 'bigInteger')]
    private int $finikEntityId;

    #[Column(type: 'string', length: 32)]
    private string $amoEntityType;

    #[Column(type: 'string', length: 64)]
    private string $amoEntityId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $importRunId = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $lastSyncedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $accountId,
        string $finikEntityType,
        int $finikEntityId,
        string $amoEntityType,
        string $amoEntityId,
        ?int $importRunId = null,
    ) {
        $this->accountId = $accountId;
        $this->finikEntityType = $finikEntityType;
        $this->finikEntityId = $finikEntityId;
        $this->amoEntityType = $amoEntityType;
        $this->amoEntityId = $amoEntityId;
        $this->importRunId = $importRunId;
        $this->lastSyncedAt = new DateTimeImmutable();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFinikEntityId(): int
    {
        return $this->finikEntityId;
    }

    public function getAmoEntityId(): string
    {
        return $this->amoEntityId;
    }

    public function touch(?int $importRunId = null): void
    {
        $this->lastSyncedAt = new DateTimeImmutable();
        if ($importRunId !== null) {
            $this->importRunId = $importRunId;
        }
    }
}
