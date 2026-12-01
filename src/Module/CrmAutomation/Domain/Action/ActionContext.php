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

namespace App\Module\CrmAutomation\Domain\Action;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationTriggerType;

/**
 * Контекст выполнения действий правила.
 *
 * `before`/`after` — снимки сущности; `outputs` — результаты предыдущих
 * действий (например, id созданного счёта для attach_file). `deadline` —
 * абсолютное время, после которого job обязан прекратить работу (5 минут).
 */
final readonly class ActionContext
{
    /**
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     * @param list<int> $causationChain
     * @param array<string, mixed> $outputs
     * @param array<string, mixed> $related
     */
    public function __construct(
        public int $ruleId,
        public CrmAutomationEntity $entity,
        public int $entityId,
        public CrmAutomationEvent $event,
        public ?int $legalEntityId,
        public array $before,
        public array $after,
        public ?int $actorId = null,
        public CrmAutomationTriggerType $triggeredByType = CrmAutomationTriggerType::System,
        public bool $dryRun = false,
        public array $causationChain = [],
        public int $branchDepth = 0,
        public ?int $jobId = null,
        public ?int $logId = null,
        public ?float $deadline = null,
        public array $outputs = [],
        public array $related = [],
    ) {}

    /**
     * @param array<array-key, mixed> $after
     */
    public function withAfter(array $after): self
    {
        return new self(
            ruleId: $this->ruleId,
            entity: $this->entity,
            entityId: $this->entityId,
            event: $this->event,
            legalEntityId: $this->legalEntityId,
            before: $this->before,
            after: $after,
            actorId: $this->actorId,
            triggeredByType: $this->triggeredByType,
            dryRun: $this->dryRun,
            causationChain: $this->causationChain,
            branchDepth: $this->branchDepth,
            jobId: $this->jobId,
            logId: $this->logId,
            deadline: $this->deadline,
            outputs: $this->outputs,
            related: $this->related,
        );
    }

    public function withBranchDepth(int $depth): self
    {
        return new self(
            ruleId: $this->ruleId,
            entity: $this->entity,
            entityId: $this->entityId,
            event: $this->event,
            legalEntityId: $this->legalEntityId,
            before: $this->before,
            after: $this->after,
            actorId: $this->actorId,
            triggeredByType: $this->triggeredByType,
            dryRun: $this->dryRun,
            causationChain: $this->causationChain,
            branchDepth: $depth,
            jobId: $this->jobId,
            logId: $this->logId,
            deadline: $this->deadline,
            outputs: $this->outputs,
            related: $this->related,
        );
    }

    /**
     * @param array<string, mixed> $outputs
     */
    public function withOutputs(array $outputs): self
    {
        return new self(
            ruleId: $this->ruleId,
            entity: $this->entity,
            entityId: $this->entityId,
            event: $this->event,
            legalEntityId: $this->legalEntityId,
            before: $this->before,
            after: $this->after,
            actorId: $this->actorId,
            triggeredByType: $this->triggeredByType,
            dryRun: $this->dryRun,
            causationChain: $this->causationChain,
            branchDepth: $this->branchDepth,
            jobId: $this->jobId,
            logId: $this->logId,
            deadline: $this->deadline,
            outputs: $outputs,
            related: $this->related,
        );
    }

    public function addOutput(string $key, mixed $value): self
    {
        $outputs = $this->outputs;
        $outputs[$key] = $value;

        return $this->withOutputs($outputs);
    }

    public function isTimedOut(?float $now = null): bool
    {
        return $this->deadline !== null && ($now ?? microtime(true)) >= $this->deadline;
    }
}
