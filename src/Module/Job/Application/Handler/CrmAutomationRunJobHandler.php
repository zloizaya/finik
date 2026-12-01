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

namespace App\Module\Job\Application\Handler;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationLogStatus;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationTriggerType;
use App\Module\CrmAutomation\Domain\Execution\CrmAutomationExecutionServiceInterface;
use App\Module\CrmAutomation\Domain\Execution\ExecutionRequest;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

use function is_array;
use function is_int;
use function is_string;
use function sprintf;

/**
 * Обработчик `crm:automation:run`.
 *
 * Payload события формирует `CrmAutomationEventListener`; delay-resume job
 * содержит `segments` (ruleId + оставшиеся действия). Сам обработчик не
 * выбирает правила — это делает движок.
 */
#[\App\Shared\Module\RequiresModule('crm-automation')]
final readonly class CrmAutomationRunJobHandler implements JobHandlerInterface
{
    public function __construct(
        private CrmAutomationExecutionServiceInterface $execution,
    ) {}

    public function getType(): JobType
    {
        return JobType::CrmAutomationRun;
    }

    public function handle(array $payload): array
    {
        $entity = CrmAutomationEntity::tryFrom((string) ($payload['entity'] ?? ''));
        $event = CrmAutomationEvent::tryFrom((string) ($payload['event'] ?? ''));
        if ($entity === null || $event === null) {
            throw new InvalidArgumentException('CRM automation payload requires valid entity and event.');
        }

        $entityId = $payload['entityId'] ?? null;
        if (!is_int($entityId) || $entityId < 1) {
            throw new InvalidArgumentException('CRM automation payload requires positive entityId.');
        }

        $before = $payload['before'] ?? [];
        $after = $payload['after'] ?? [];
        if (!is_array($before) || !is_array($after)) {
            throw new InvalidArgumentException('CRM automation payload before/after must be objects.');
        }

        $request = new ExecutionRequest(
            entity: $entity,
            event: $event,
            entityId: $entityId,
            legalEntityId: isset($payload['legalEntityId']) ? (int) $payload['legalEntityId'] : null,
            before: $before,
            after: $after,
            eventVersion: (int) ($payload['eventVersion'] ?? 1),
            idempotencyKey: isset($payload['idempotencyKey']) && is_string($payload['idempotencyKey'])
                ? $payload['idempotencyKey']
                : null,
            triggeredByType: CrmAutomationTriggerType::tryFrom((string) ($payload['triggeredByType'] ?? 'system'))
                ?? CrmAutomationTriggerType::System,
            triggeredByUserId: isset($payload['triggeredByUserId']) ? (int) $payload['triggeredByUserId'] : null,
            jobId: isset($payload['jobId']) ? (int) $payload['jobId'] : null,
            ruleId: isset($payload['ruleId']) ? (int) $payload['ruleId'] : null,
            causationChain: $this->intList($payload['causationChain'] ?? []),
            resumed: (bool) ($payload['resumed'] ?? false),
            deadline: microtime(true) + 300,
            segments: $this->segments($payload['segments'] ?? []),
            occurredAt: isset($payload['occurredAt']) && is_string($payload['occurredAt'])
                ? new DateTimeImmutable($payload['occurredAt'])
                : null,
        );

        $result = $this->execution->execute($request);

        $failed = 0;
        $other = 0;
        foreach ($result->rules as $ruleResult) {
            if ($ruleResult->status === CrmAutomationLogStatus::Failed) {
                $failed++;
            } else {
                $other++;
            }
        }

        if ($failed > 0 && $other === 0) {
            throw new RuntimeException('CRM automation rule execution failed.');
        }

        return [
            'status' => $result->idempotentSkip ? 'skipped' : 'done',
            'reason' => $result->skipReason,
            'matched' => $result->matchedCount(),
            'rules' => $result->toArray()['rules'],
        ];
    }

    /**
     * @return list<int>
     */
    private function intList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $result[] = (int) $item;
            }
        }

        return $result;
    }

    /**
     * @return list<array{ruleId: int, actions: array<array-key, mixed>}>
     */
    private function segments(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $segments = [];
        foreach ($value as $segment) {
            if (!is_array($segment) || !isset($segment['ruleId'])) {
                continue;
            }
            $actions = $segment['actions'] ?? null;
            if (!is_array($actions)) {
                continue;
            }
            $segments[] = [
                'ruleId' => (int) $segment['ruleId'],
                'actions' => $actions,
            ];
        }

        return $segments;
    }
}
