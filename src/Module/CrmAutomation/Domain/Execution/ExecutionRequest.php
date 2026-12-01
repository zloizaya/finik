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

namespace App\Module\CrmAutomation\Domain\Execution;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationTriggerType;
use DateTimeImmutable;

/**
 * Запрос на исполнение правил.
 *
 * `ruleId` задаёт прямой запуск (ручной run, run_rule, delay-resume); null —
 * обычный событийный запуск с выборкой всех активных правил.
 */
final readonly class ExecutionRequest
{
    /**
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     * @param list<int> $causationChain
     * @param list<array{ruleId: int, actions: array<array-key, mixed>}> $segments
     */
    public function __construct(
        public CrmAutomationEntity $entity,
        public CrmAutomationEvent $event,
        public int $entityId,
        public ?int $legalEntityId,
        public array $before,
        public array $after,
        public int $eventVersion = 1,
        public ?string $idempotencyKey = null,
        public CrmAutomationTriggerType $triggeredByType = CrmAutomationTriggerType::System,
        public ?int $triggeredByUserId = null,
        public ?int $jobId = null,
        public ?int $ruleId = null,
        public array $causationChain = [],
        public bool $dryRun = false,
        public bool $resumed = false,
        public ?float $deadline = null,
        public array $segments = [],
        public ?DateTimeImmutable $occurredAt = null,
    ) {}

    public function isTimedOut(?float $now = null): bool
    {
        return $this->deadline !== null && ($now ?? microtime(true)) >= $this->deadline;
    }
}
