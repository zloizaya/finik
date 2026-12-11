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

#[Entity(table: 'crm_status_mappings')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoStatusMapping
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'bigInteger')]
    private int $amoPipelineId;

    #[Column(type: 'bigInteger')]
    private int $amoStatusId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $finikStageId = null;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $name = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(string $accountId, int $amoPipelineId, int $amoStatusId, ?string $name = null)
    {
        $this->accountId = $accountId;
        $this->amoPipelineId = $amoPipelineId;
        $this->amoStatusId = $amoStatusId;
        $this->name = $name;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getFinikStageId(): ?int
    {
        return $this->finikStageId;
    }

    public function linkFinik(int $stageId): void
    {
        $this->finikStageId = $stageId;
        $this->updatedAt = new DateTimeImmutable();
    }
}
