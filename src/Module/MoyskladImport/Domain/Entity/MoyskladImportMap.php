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

namespace App\Module\MoyskladImport\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function max;
use function sprintf;
use function trim;

/**
 * Соответствие «сущность МойСклад → запись Finik» для идемпотентного импорта.
 */
#[Entity(table: 'moysklad_import_map')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class MoyskladImportMap
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $entityType;

    #[Column(type: 'string(128)')]
    private string $moyskladId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $finikId = null;

    #[Column(type: 'string(64)')]
    private string $hash;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $syncedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $entityType,
        string $moyskladId,
        string $hash,
        ?int $finikId = null,
        ?DateTimeImmutable $syncedAt = null,
    ) {
        $entityType = trim($entityType);
        $moyskladId = trim($moyskladId);
        if ($entityType === '' || $moyskladId === '') {
            throw new InvalidArgumentException('entityType и moyskladId не могут быть пустыми.');
        }
        if ($hash === '') {
            throw new InvalidArgumentException('hash не может быть пустым.');
        }
        $this->entityType = $entityType;
        $this->moyskladId = $moyskladId;
        $this->hash = $hash;
        $this->finikId = $finikId;
        $this->syncedAt = $syncedAt;
        $now = new DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function getMoyskladId(): string
    {
        return $this->moyskladId;
    }

    public function getFinikId(): ?int
    {
        return $this->finikId;
    }

    public function getHash(): string
    {
        return $this->hash;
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

    public function markSynced(int $finikId, string $hash, ?DateTimeImmutable $syncedAt = null): void
    {
        if ($finikId <= 0) {
            throw new InvalidArgumentException(sprintf('Некорректный finikId: %d.', $finikId));
        }
        if (trim($hash) === '') {
            throw new InvalidArgumentException('hash не может быть пустым.');
        }
        $this->finikId = max(1, $finikId);
        $this->hash = $hash;
        $now = new DateTimeImmutable();
        $this->syncedAt = $syncedAt ?? $now;
        $this->updatedAt = $now;
    }
}
