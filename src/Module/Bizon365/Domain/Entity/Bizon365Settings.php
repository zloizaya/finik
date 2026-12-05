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

use function trim;

/**
 * Настройки интеграции Bizon365. Одна строка на установку.
 */
#[Entity(table: 'bizon365_settings')]
class Bizon365Settings
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $projectId = '';

    /** Шифротекст SecretBox; plain-токен в сущности не хранится. */
    #[Column(type: 'text', nullable: true)]
    private ?string $apiTokenEncrypted = null;

    #[Column(type: 'boolean')]
    private bool $isEnabled = false;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $lastSyncAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(string $projectId = '', ?string $apiTokenEncrypted = null, bool $isEnabled = false)
    {
        $this->projectId = trim($projectId);
        $this->apiTokenEncrypted = $apiTokenEncrypted;
        $this->isEnabled = $isEnabled;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProjectId(): string
    {
        return $this->projectId;
    }

    public function getApiTokenEncrypted(): ?string
    {
        return $this->apiTokenEncrypted;
    }

    public function isEnabled(): bool
    {
        return $this->isEnabled;
    }

    public function getLastSyncAt(): ?DateTimeImmutable
    {
        return $this->lastSyncAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeProjectId(string $projectId): void
    {
        $this->projectId = trim($projectId);
        $this->touch();
    }

    public function changeApiTokenEncrypted(?string $apiTokenEncrypted): void
    {
        $this->apiTokenEncrypted = $apiTokenEncrypted;
        $this->touch();
    }

    public function changeEnabled(bool $isEnabled): void
    {
        $this->isEnabled = $isEnabled;
        $this->touch();
    }

    public function markSyncedAt(DateTimeImmutable $at): void
    {
        $this->lastSyncAt = $at;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
