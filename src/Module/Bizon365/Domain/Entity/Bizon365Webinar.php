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

use App\Module\Bizon365\Domain\Enum\BizonWebinarType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Вебинар Bizon365, синхронизированный в Finik.
 */
#[Entity(table: 'bizon365_webinars')]
class Bizon365Webinar
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 128)]
    private string $externalId;

    #[Column(type: 'string', length: 16)]
    private string $type;

    #[Column(type: 'string', length: 512)]
    private string $title = '';

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $startedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $syncedAt;

    /** @var array<string, mixed>|null */
    #[Column(type: 'json', typecast: 'json', nullable: true)]
    private ?array $rawReport = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<string, mixed>|null $rawReport
     */
    public function __construct(
        string $externalId,
        BizonWebinarType $type,
        string $title,
        ?DateTimeImmutable $startedAt = null,
        ?array $rawReport = null,
    ) {
        $externalId = trim($externalId);
        if ($externalId === '') {
            throw new InvalidArgumentException('Bizon365 webinar id must not be empty.');
        }

        $this->externalId = $externalId;
        $this->type = $type->value;
        $this->title = trim($title);
        $this->startedAt = $startedAt;
        $this->rawReport = $rawReport;
        $this->syncedAt = new DateTimeImmutable();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExternalId(): string
    {
        return $this->externalId;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getSyncedAt(): DateTimeImmutable
    {
        return $this->syncedAt;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRawReport(): ?array
    {
        return $this->rawReport;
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
     * @param array<string, mixed>|null $rawReport
     */
    public function refresh(
        BizonWebinarType $type,
        string $title,
        ?DateTimeImmutable $startedAt,
        ?array $rawReport,
        DateTimeImmutable $syncedAt,
    ): void {
        $this->type = $type->value;
        $this->title = trim($title);
        $this->startedAt = $startedAt;
        $this->rawReport = $rawReport;
        $this->syncedAt = $syncedAt;
        $this->updatedAt = new DateTimeImmutable();
    }
}
