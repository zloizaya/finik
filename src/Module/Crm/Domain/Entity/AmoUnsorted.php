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
 * Неразобранное amoCRM. Каждая запись превращается в сделку отдельной
 * воронки; `deal_id` связывает архив с созданной сделкой Finik.
 */
#[Entity(table: 'crm_unsorted')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoUnsorted
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'string', length: 64)]
    private string $amoUnsortedId;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $uid = null;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $sourceId = null;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $sourceType = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $sourceName = null;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $category = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $amoPipelineId = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $title = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $dealId = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $amoCreatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $amoUpdatedAt = null;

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
        string $amoUnsortedId,
        array $rawPayload,
        ?string $uid = null,
        ?string $sourceId = null,
        ?string $sourceType = null,
        ?string $sourceName = null,
        ?string $category = null,
        ?int $amoPipelineId = null,
        ?string $title = null,
        ?DateTimeImmutable $amoCreatedAt = null,
        ?DateTimeImmutable $amoUpdatedAt = null,
    ) {
        $this->accountId = $accountId;
        $this->amoUnsortedId = $amoUnsortedId;
        $this->rawPayload = $rawPayload;
        $this->uid = $uid;
        $this->sourceId = $sourceId;
        $this->sourceType = $sourceType;
        $this->sourceName = $sourceName;
        $this->category = $category;
        $this->amoPipelineId = $amoPipelineId;
        $this->title = $title;
        $this->amoCreatedAt = $amoCreatedAt;
        $this->amoUpdatedAt = $amoUpdatedAt;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDealId(): ?int
    {
        return $this->dealId;
    }

    public function markDeal(int $dealId): void
    {
        $this->dealId = $dealId;
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * @param array<string, mixed> $rawPayload
     */
    public function refresh(
        array $rawPayload,
        ?string $uid,
        ?string $sourceId,
        ?string $sourceType,
        ?string $sourceName,
        ?string $category,
        ?int $amoPipelineId,
        ?string $title,
        ?DateTimeImmutable $amoCreatedAt,
        ?DateTimeImmutable $amoUpdatedAt,
    ): void {
        $this->rawPayload = $rawPayload;
        $this->uid = $uid;
        $this->sourceId = $sourceId;
        $this->sourceType = $sourceType;
        $this->sourceName = $sourceName;
        $this->category = $category;
        $this->amoPipelineId = $amoPipelineId;
        $this->title = $title;
        $this->amoCreatedAt = $amoCreatedAt;
        $this->amoUpdatedAt = $amoUpdatedAt;
    }
}
