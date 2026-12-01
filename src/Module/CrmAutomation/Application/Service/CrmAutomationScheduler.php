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

namespace App\Module\CrmAutomation\Application\Service;

use App\Module\CrmAutomation\Domain\Condition\ConditionContext;
use App\Module\CrmAutomation\Domain\Condition\ConditionEngineInterface;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationTriggerType;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRuleRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationScheduleRunRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationEntityGatewayInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationSchedulerInterface;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Repository\JobRepositoryInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

use function count;
use function is_array;

/**
 * Планировщик периодических правил.
 *
 * `entity` правила задаёт, какие объекты сканировать; `targetFilter` —
 * дополнительные условия (тот же язык, что conditions, но применяется до
 * постановки job). Идемпотентность — уникальная пара `(ruleId, periodKey)`.
 */
final readonly class CrmAutomationScheduler implements CrmAutomationSchedulerInterface
{
    public function __construct(
        private CrmAutomationRuleRepositoryInterface $rules,
        private CrmAutomationScheduleRunRepositoryInterface $scheduleRuns,
        private CrmAutomationEntityGatewayInterface $gateway,
        private ConditionEngineInterface $conditions,
        private JobRepositoryInterface $jobs,
        private LoggerInterface $logger,
    ) {}

    public function schedule(DateTimeImmutable $now, bool $dryRun = false): array
    {
        $processed = 0;
        $enqueued = 0;
        $skipped = 0;
        $errors = [];

        foreach ($this->rules->findActiveScheduleRules() as $rule) {
            $processed++;
            $periodKey = $this->periodKey($rule->getEvent(), $now);
            $ruleId = (int) $rule->getId();

            if ($this->scheduleRuns->exists($ruleId, $periodKey)) {
                $skipped++;

                continue;
            }

            $conditionErrors = $this->conditions->validate($rule->getEntity(), $rule->getConditions());
            if ($conditionErrors !== []) {
                $errors[] = ['ruleId' => $ruleId, 'message' => $conditionErrors[0]->message];
                $skipped++;

                continue;
            }

            $targetFilter = $rule->getTargetFilter();
            if ($targetFilter !== null) {
                $filterErrors = $this->conditions->validate($rule->getEntity(), $targetFilter);
                if ($filterErrors !== []) {
                    $errors[] = ['ruleId' => $ruleId, 'message' => $filterErrors[0]->message];
                    $skipped++;

                    continue;
                }
            }

            try {
                $targets = $this->gateway->all($rule->getEntity(), $rule->getLegalEntityId());
            } catch (Throwable $exception) {
                $errors[] = ['ruleId' => $ruleId, 'message' => $exception->getMessage()];
                $skipped++;

                continue;
            }

            $matched = 0;
            foreach ($targets as $target) {
                $snapshot = is_array($target['snapshot'] ?? null) ? $target['snapshot'] : [];
                $context = new ConditionContext(
                    entity: $rule->getEntity(),
                    before: [],
                    after: $snapshot,
                    event: $rule->getEvent(),
                );

                if ($targetFilter !== null && $targetFilter !== []
                    && !$this->conditions->evaluate($targetFilter, $context)
                ) {
                    continue;
                }

                if ($rule->getConditions() !== [] && !$this->conditions->evaluate($rule->getConditions(), $context)) {
                    continue;
                }

                $matched++;
                if ($dryRun) {
                    continue;
                }

                $payload = [
                    'entity' => $rule->getEntity()->value,
                    'event' => $rule->getEvent()->value,
                    'entityId' => $target['id'],
                    'legalEntityId' => $target['legalEntityId'],
                    'before' => [],
                    'after' => $snapshot,
                    'eventVersion' => 1,
                    'triggeredByType' => CrmAutomationTriggerType::Schedule->value,
                    'triggeredByUserId' => null,
                    'ruleId' => $ruleId,
                    'idempotencyKey' => 'schedule:' . $ruleId . ':' . $periodKey . ':' . $target['id'],
                    'causationChain' => [],
                    'resumed' => false,
                ];

                $this->jobs->enqueue(JobType::CrmAutomationRun, $payload, 3);
                $enqueued++;
            }

            if (!$dryRun) {
                $this->scheduleRuns->mark($ruleId, $periodKey);
            }

            if ($matched === 0) {
                $skipped++;
            }

            $this->logger->info('CRM automation schedule processed rule.', [
                'ruleId' => $ruleId,
                'periodKey' => $periodKey,
                'targets' => count($targets),
                'matched' => $matched,
                'dryRun' => $dryRun,
            ]);
        }

        return [
            'processed' => $processed,
            'enqueued' => $enqueued,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    public function periodKey(CrmAutomationEvent $event, DateTimeImmutable $now): string
    {
        return match ($event) {
            CrmAutomationEvent::ScheduleDaily => $now->format('Y-m-d'),
            CrmAutomationEvent::ScheduleWeekly => sprintf('%s-W%02d', $now->format('o'), (int) $now->format('W')),
            CrmAutomationEvent::ScheduleMonthly => $now->format('Y-m'),
            default => throw new \InvalidArgumentException('Period key is defined only for schedule events.'),
        };
    }
}
