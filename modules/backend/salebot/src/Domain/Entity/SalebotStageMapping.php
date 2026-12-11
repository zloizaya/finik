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

namespace App\Module\Salebot\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Явный маппинг этапа воронки Salebot на этап сделки Finik.
 *
 * Несматченные этапы создаются с пустым `finikStageId` и отображаются в
 * настройках, чтобы администратор назначил воронку и этап.
 */
#[Entity(table: 'salebot_stage_mappings')]
class SalebotStageMapping
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 128)]
    private string $salebotFunnelId;

    #[Column(type: 'string', length: 128)]
    private string $salebotStageId;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $salebotStageName = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $finikPipelineId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $finikStageId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(string $salebotFunnelId, string $salebotStageId, ?string $salebotStageName = null)
    {
        $this->salebotFunnelId = trim($salebotFunnelId);
        $this->salebotStageId = trim($salebotStageId);
        if ($this->salebotStageId === '') {
            throw new InvalidArgumentException('Salebot stage id must not be empty.');
        }

        $this->salebotStageName = $salebotStageName === null || trim($salebotStageName) === ''
            ? null
            : trim($salebotStageName);
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSalebotFunnelId(): string
    {
        return $this->salebotFunnelId;
    }

    public function getSalebotStageId(): string
    {
        return $this->salebotStageId;
    }

    public function getSalebotStageName(): ?string
    {
        return $this->salebotStageName;
    }

    public function getFinikPipelineId(): ?int
    {
        return $this->finikPipelineId;
    }

    public function getFinikStageId(): ?int
    {
        return $this->finikStageId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeName(?string $name): void
    {
        $this->salebotStageName = $name === null || trim($name) === '' ? null : trim($name);
        $this->touch();
    }

    public function linkFinik(int $pipelineId, int $stageId): void
    {
        if ($pipelineId < 1 || $stageId < 1) {
            throw new InvalidArgumentException('Finik pipeline and stage ids must be positive.');
        }

        $this->finikPipelineId = $pipelineId;
        $this->finikStageId = $stageId;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
