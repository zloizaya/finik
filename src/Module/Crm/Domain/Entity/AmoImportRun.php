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

use App\Module\Crm\Domain\Enum\AmoImportPhase;
use App\Module\Crm\Domain\Enum\AmoImportStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Один запуск extract/load/verify. Служит чекпоинтом: cursor и счётчики
 * позволяют продолжить миграцию после паузы или падения.
 */
#[Entity(table: 'crm_amocrm_import_runs')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoImportRun
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 16)]
    private string $phase;

    #[Column(type: 'string', length: 32)]
    private string $entityType;

    #[Column(type: 'string', length: 16)]
    private string $status = 'pending';

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $cursor = null;

    #[Column(type: 'integer')]
    private int $extractedCount = 0;

    #[Column(type: 'integer')]
    private int $loadedCount = 0;

    #[Column(type: 'integer')]
    private int $skippedCount = 0;

    #[Column(type: 'integer')]
    private int $failedCount = 0;

    /** @var array<string, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $options = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $lastError = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $startedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        AmoImportPhase $phase,
        string $entityType,
        array $options = [],
    ) {
        $entityType = trim($entityType);
        if ($entityType === '') {
            throw new InvalidArgumentException('Import entity type must not be empty.');
        }

        $this->phase = $phase->value;
        $this->entityType = $entityType;
        $this->options = $options === [] ? null : $options;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPhase(): AmoImportPhase
    {
        return AmoImportPhase::from($this->phase);
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function getStatus(): AmoImportStatus
    {
        return AmoImportStatus::from($this->status);
    }

    public function getCursor(): ?string
    {
        return $this->cursor;
    }

    public function getExtractedCount(): int
    {
        return $this->extractedCount;
    }

    public function getLoadedCount(): int
    {
        return $this->loadedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function getFailedCount(): int
    {
        return $this->failedCount;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function start(): void
    {
        $this->status = AmoImportStatus::RUNNING->value;
        $this->startedAt = new DateTimeImmutable();
        $this->lastError = null;
    }

    public function setCursor(?string $cursor): void
    {
        $this->cursor = $cursor === null ? null : mb_substr($cursor, 0, 255);
    }

    public function addExtracted(int $count): void
    {
        $this->extractedCount += max(0, $count);
    }

    public function addLoaded(int $count): void
    {
        $this->loadedCount += max(0, $count);
    }

    public function addSkipped(int $count): void
    {
        $this->skippedCount += max(0, $count);
    }

    public function addFailed(int $count): void
    {
        $this->failedCount += max(0, $count);
    }

    public function complete(): void
    {
        $this->status = AmoImportStatus::COMPLETED->value;
        $this->cursor = null;
        $this->finishedAt = new DateTimeImmutable();
    }

    public function noteError(string $error): void
    {
        $this->lastError = mb_substr($error, 0, 4000);
    }

    public function fail(string $error): void
    {
        $this->status = AmoImportStatus::FAILED->value;
        $this->lastError = mb_substr($error, 0, 4000);
        $this->finishedAt = new DateTimeImmutable();
    }

    public function pause(): void
    {
        $this->status = AmoImportStatus::PAUSED->value;
    }

    public function resume(): void
    {
        $this->status = AmoImportStatus::RUNNING->value;
        $this->finishedAt = null;
        $this->lastError = null;
    }
}
