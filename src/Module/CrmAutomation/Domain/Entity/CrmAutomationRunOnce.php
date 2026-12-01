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

namespace App\Module\CrmAutomation\Domain\Entity;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Факт срабатывания правила с `runOnce = true`.
 *
 * Уникальный индекс `(rule_id, entity, entity_id)` не даёт правилу
 * сработать на одну и ту же сущность повторно.
 */
#[Entity(table: 'crm_automation_run_once')]
class CrmAutomationRunOnce
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $ruleId;

    #[Column(type: 'string(32)')]
    private string $entity;

    #[Column(type: 'integer')]
    private int $entityId;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(int $ruleId, CrmAutomationEntity $entity, int $entityId)
    {
        $this->ruleId = $ruleId;
        $this->entity = $entity->value;
        $this->entityId = $entityId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRuleId(): int
    {
        return $this->ruleId;
    }

    public function getEntity(): CrmAutomationEntity
    {
        return CrmAutomationEntity::from($this->entity);
    }

    public function getEntityId(): int
    {
        return $this->entityId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
