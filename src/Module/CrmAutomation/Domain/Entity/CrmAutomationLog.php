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
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationLogStatus;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationTriggerType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Аудит одного срабатывания правила.
 *
 * `actions_result` — массив результатов по каждому действию (`status`,
 * `error`, `durationMs`); `causation_chain` — цепочка ruleId для recursion
 * guard. Запись неизменяема после создания.
 */
#[Entity(table: 'crm_automation_log')]
class CrmAutomationLog
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $ruleId;

    #[Column(type: 'string(32)')]
    private string $entity;

    #[Column(type: 'integer')]
    private int $entityId;

    #[Column(type: 'string(64)')]
    private string $event;

    #[Column(type: 'string(16)')]
    private string $status;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $matchedConditions;

    /** @var array<array-key, mixed> */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $actionsResult;

    /** @var array<array-key, mixed> */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $causationChain;

    #[Column(type: 'string(16)')]
    private string $triggeredByType;

    #[Column(type: 'integer', nullable: true)]
    private ?int $triggeredByUserId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $jobId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    /**
     * @param array<array-key, mixed> $actionsResult
     * @param array<array-key, mixed> $causationChain
     */
    public function __construct(
        int $ruleId,
        CrmAutomationEntity $entity,
        int $entityId,
        CrmAutomationEvent $event,
        CrmAutomationLogStatus $status,
        bool $matchedConditions,
        array $actionsResult,
        array $causationChain,
        CrmAutomationTriggerType $triggeredByType,
        ?int $triggeredByUserId = null,
        ?int $jobId = null,
    ) {
        $this->ruleId = $ruleId;
        $this->entity = $entity->value;
        $this->entityId = $entityId;
        $this->event = $event->value;
        $this->status = $status->value;
        $this->matchedConditions = $matchedConditions;
        $this->actionsResult = $actionsResult;
        $this->causationChain = $causationChain;
        $this->triggeredByType = $triggeredByType->value;
        $this->triggeredByUserId = $triggeredByUserId;
        $this->jobId = $jobId;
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

    public function getEvent(): CrmAutomationEvent
    {
        return CrmAutomationEvent::from($this->event);
    }

    public function getStatus(): CrmAutomationLogStatus
    {
        return CrmAutomationLogStatus::from($this->status);
    }

    public function isMatchedConditions(): bool
    {
        return $this->matchedConditions;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getActionsResult(): array
    {
        return $this->actionsResult;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getCausationChain(): array
    {
        return $this->causationChain;
    }

    public function getTriggeredByType(): CrmAutomationTriggerType
    {
        return CrmAutomationTriggerType::from($this->triggeredByType);
    }

    public function getTriggeredByUserId(): ?int
    {
        return $this->triggeredByUserId;
    }

    public function getJobId(): ?int
    {
        return $this->jobId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Дописать результат после выполнения действий.
     *
     * @param array<array-key, mixed> $actionsResult
     */
    public function recordResult(
        CrmAutomationLogStatus $status,
        bool $matchedConditions,
        array $actionsResult,
    ): void {
        $this->status = $status->value;
        $this->matchedConditions = $matchedConditions;
        $this->actionsResult = $actionsResult;
    }
}
