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

namespace App\Module\CrmAutomation\Application\Execution;

use App\Module\CrmAutomation\Domain\Action\ActionContext;
use App\Module\CrmAutomation\Domain\Action\ActionExecutionResult;
use App\Module\CrmAutomation\Domain\Action\ActionExecutorInterface;
use App\Module\CrmAutomation\Domain\Action\ActionValidatorInterface;
use App\Module\CrmAutomation\Domain\Condition\ConditionContext;
use App\Module\CrmAutomation\Domain\Condition\ConditionEngineInterface;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationLog;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRunOnce;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationLogStatus;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationTriggerType;
use App\Module\CrmAutomation\Domain\Execution\CrmAutomationExecutionServiceInterface;
use App\Module\CrmAutomation\Domain\Execution\ExecutionRequest;
use App\Module\CrmAutomation\Domain\Execution\ExecutionResult;
use App\Module\CrmAutomation\Domain\Execution\RuleExecutionResult;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationIdempotencyRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationLogRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRuleRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRunOnceRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationEntityGatewayInterface;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Repository\JobRepositoryInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

use function array_key_exists;
use function array_merge;
use function array_slice;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function max;
use function microtime;
use function sprintf;
use function trim;

/**
 * Движок исполнения правил автоматизации.
 *
 * Гарантии:
 * - правила выбираются по entity+event, priority ASC, id ASC;
 * - условия, stopOnMatch и runOnce применяются в порядке правил;
 * - recursion guard: цепочка ruleId не длиннее 25 и не содержит повторов;
 * - branch depth <= 5; job deadline — 5 минут от старта;
 * - действия изолированы: ошибка одного даёт partial, остальные выполняются;
 * - delay перепланирует job через `available_at`;
 * - dry-run не пишет в БД и не делает внешних вызовов.
 */
final readonly class CrmAutomationExecutionService implements CrmAutomationExecutionServiceInterface
{
    public const MAX_CAUSATION_CHAIN = 25;
    public const MAX_BRANCH_DEPTH = 5;
    public const JOB_TIMEOUT_SECONDS = 300;

    public function __construct(
        private CrmAutomationRuleRepositoryInterface $rules,
        private CrmAutomationLogRepositoryInterface $logs,
        private CrmAutomationRunOnceRepositoryInterface $runOnce,
        private CrmAutomationIdempotencyRepositoryInterface $idempotency,
        private ConditionEngineInterface $conditions,
        private ActionExecutorInterface $executor,
        private ActionValidatorInterface $actionValidator,
        private CrmAutomationEntityGatewayInterface $gateway,
        private JobRepositoryInterface $jobs,
        private LoggerInterface $logger,
    ) {}

    public function execute(ExecutionRequest $request): ExecutionResult
    {
        if ($request->segments !== []) {
            return $this->executeSegments($request);
        }

        $claimed = false;
        if (!$request->dryRun && !$request->resumed && $request->idempotencyKey !== null) {
            $claimed = $this->idempotency->claim($request->idempotencyKey);
            if (!$claimed) {
                return new ExecutionResult([], true, 'idempotency_key_exists');
            }
        }

        try {
            if ($request->ruleId !== null) {
                $rule = $this->rules->findById($request->ruleId);
                if ($rule === null) {
                    return new ExecutionResult([], false, 'rule_not_found');
                }

                $directExecution = new ExecutionResult([$this->executeRule($rule, $request, false)]);
                if ($claimed && $this->hasHardFailure($directExecution) && $request->idempotencyKey !== null) {
                    $this->idempotency->release($request->idempotencyKey);
                }

                return $directExecution;
            }

            $results = [];
            $rules = $this->rules->findActiveForEvent(
                $request->entity,
                $request->event,
                $request->legalEntityId,
            );

            foreach ($rules as $rule) {
                $result = $this->executeRule($rule, $request, false);
                $results[] = $result;

                if ($result->matched && $result->skippedReason === null && $rule->isStopOnMatch()) {
                    break;
                }
            }

            $execution = new ExecutionResult($results);
            if ($claimed && $this->hasHardFailure($execution)) {
                $this->idempotency->release((string) $request->idempotencyKey);
            }

            return $execution;
        } catch (Throwable $exception) {
            if ($claimed && $request->idempotencyKey !== null) {
                $this->idempotency->release($request->idempotencyKey);
            }

            $this->logger->error('CRM automation execution failed.', [
                'exception' => $exception,
                'entity' => $request->entity->value,
                'event' => $request->event->value,
                'entityId' => $request->entityId,
            ]);

            throw $exception;
        }
    }

    public function dryRun(CrmAutomationRule $rule, ExecutionRequest $request): array
    {
        $context = new ConditionContext(
            entity: $rule->getEntity(),
            before: $request->before,
            after: $request->after,
            event: $rule->getEvent(),
        );

        $errors = $this->conditions->validate($rule->getEntity(), $rule->getConditions());
        $matched = $errors === [] && $this->conditions->evaluate($rule->getConditions(), $context);
        $planned = [];
        $this->planActions($rule->getEntity(), $rule->getActions(), $planned);

        return [
            'matched' => $matched,
            'skippedReason' => $matched ? null : ($errors === [] ? 'conditions_not_matched' : 'conditions_invalid'),
            'matchedPaths' => $errors === [] ? $this->conditions->matchedPaths($rule->getConditions(), $context) : [],
            'conditionsValid' => $errors === [],
            'conditionsErrors' => array_map(
                static fn($error): array => $error->toArray(),
                $errors,
            ),
            'plannedActions' => $planned,
        ];
    }

    /**
     * @param list<array{index: int, type: string, params: array<array-key, mixed>, path: string, valid: bool, errors: list<array{path: string, message: string}>}> $planned
     */
    private function planActions(
        \App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity $entity,
        array $actions,
        array &$planned,
        string $path = 'actions',
    ): void {
        foreach ($actions as $index => $action) {
            if (!is_array($action)) {
                continue;
            }
            $type = isset($action['type']) && is_string($action['type']) ? $action['type'] : '';
            $params = isset($action['params']) && is_array($action['params']) ? $action['params'] : [];
            $actionPath = $path . '.' . $index;
            $errors = $this->actionValidator->validateParams($type, $params, $actionPath . '.params', $entity);
            $planned[] = [
                'index' => (int) $index,
                'type' => $type,
                'params' => $params,
                'path' => $actionPath,
                'valid' => $errors === [],
                'errors' => array_map(
                    static fn($error): array => $error->toArray(),
                    $errors,
                ),
            ];

            if ($type === 'branch') {
                foreach (['then', 'else'] as $branchKey) {
                    $nested = $params[$branchKey] ?? null;
                    if (is_array($nested)) {
                        $this->planActions($entity, $nested, $planned, $actionPath . '.params.' . $branchKey);
                    }
                }
            }
        }
    }

    private function executeRule(CrmAutomationRule $rule, ExecutionRequest $request, bool $nested): RuleExecutionResult
    {
        $ruleId = (int) $rule->getId();
        $chain = $request->causationChain;

        if (count($chain) >= self::MAX_CAUSATION_CHAIN || in_array($ruleId, $chain, true)) {
            $result = new RuleExecutionResult(
                $ruleId,
                CrmAutomationLogStatus::Skipped,
                false,
                [],
                'recursion_guard',
            );
            $this->writeLog($rule, $request, $result, $chain);

            return $result;
        }

        $chain[] = $ruleId;
        if ($request->isTimedOut()) {
            $result = new RuleExecutionResult($ruleId, CrmAutomationLogStatus::Skipped, false, [], 'timeout');
            $this->writeLog($rule, $request, $result, $chain);

            return $result;
        }

        $conditionContext = new ConditionContext(
            entity: $rule->getEntity(),
            before: $request->before,
            after: $request->after,
            event: $rule->getEvent(),
        );

        $conditionErrors = $this->conditions->validate($rule->getEntity(), $rule->getConditions());
        if ($conditionErrors !== []) {
            $result = new RuleExecutionResult(
                $ruleId,
                CrmAutomationLogStatus::Skipped,
                false,
                [],
                'conditions_invalid',
                $conditionErrors[0]->message,
            );
            $this->writeLog($rule, $request, $result, $chain);

            return $result;
        }

        if (!$this->conditions->evaluate($rule->getConditions(), $conditionContext)) {
            $result = new RuleExecutionResult(
                $ruleId,
                CrmAutomationLogStatus::Skipped,
                false,
                [],
                'conditions_not_matched',
            );
            $this->writeLog($rule, $request, $result, $chain);

            return $result;
        }

        if ($rule->isRunOnce() && $this->runOnce->exists($ruleId, $rule->getEntity(), $request->entityId)) {
            $result = new RuleExecutionResult(
                $ruleId,
                CrmAutomationLogStatus::Skipped,
                true,
                [],
                'run_once',
            );
            $this->writeLog($rule, $request, $result, $chain);

            return $result;
        }

        if ($request->dryRun) {
            return new RuleExecutionResult($ruleId, CrmAutomationLogStatus::Success, true);
        }

        $log = $this->createLog($rule, $request, $chain, true);
        $context = $this->actionContext($rule, $request, $chain, $log->getId());

        $execution = $this->executeActions($rule->getActions(), $context, 0);
        $status = $this->aggregateStatus($execution['results']);

        if ($execution['delay'] !== null) {
            $this->reschedule($rule, $request, $execution['delay'], $chain);
        }

        if ($rule->isRunOnce()) {
            try {
                $this->runOnce->save(new CrmAutomationRunOnce($ruleId, $rule->getEntity(), $request->entityId));
            } catch (Throwable) {
                // Уникальный индекс run_once — повторная запись не ошибка.
            }
        }

        $result = new RuleExecutionResult(
            $ruleId,
            $status,
            true,
            $execution['results'],
            null,
            $execution['error'],
        );
        $log->recordResult($status, true, $this->actionsToArray($execution['results']));
        $this->logs->save($log);

        return $result;
    }

    private function executeSegments(ExecutionRequest $request): ExecutionResult
    {
        $results = [];
        foreach ($request->segments as $segment) {
            $rule = $this->rules->findById($segment['ruleId']);
            if ($rule === null) {
                continue;
            }

            $log = $this->createLog($rule, $request, $request->causationChain, true);
            $context = $this->actionContext($rule, $request, $request->causationChain, $log->getId());
            $execution = $this->executeActions($segment['actions'], $context, 0);
            $status = $this->aggregateStatus($execution['results']);

            if ($execution['delay'] !== null) {
                $this->reschedule($rule, $request, $execution['delay'], $request->causationChain);
            }

            $log->recordResult($status, true, $this->actionsToArray($execution['results']));
            $this->logs->save($log);

            $results[] = new RuleExecutionResult($rule->getId() ?? 0, $status, true, $execution['results']);
        }

        return new ExecutionResult($results);
    }

    /**
     * @param array<array-key, mixed> $actions
     * @return array{
     *     results: list<ActionExecutionResult>,
     *     delay: array{at: DateTimeImmutable, segments: list<array{ruleId: int, actions: array<array-key, mixed>}>}|null,
     *     error: string|null
     * }
     */
    private function executeActions(array $actions, ActionContext $context, int $branchDepth): array
    {
        $results = [];
        $error = null;
        $indexes = array_keys($actions);

        foreach ($indexes as $position => $index) {
            $action = $actions[$index];
            if (!is_array($action)) {
                $results[] = ActionExecutionResult::failed('unknown', 'Action must be an object.');
                $error ??= 'Action must be an object.';
                continue;
            }

            if ($context->isTimedOut()) {
                $results[] = ActionExecutionResult::failed('timeout', 'Execution timeout exceeded.');
                $error ??= 'Execution timeout exceeded.';

                return ['results' => $results, 'delay' => null, 'error' => $error];
            }

            $type = isset($action['type']) && is_string($action['type']) ? $action['type'] : '';
            $params = isset($action['params']) && is_array($action['params']) ? $action['params'] : [];

            if ($type === 'delay') {
                $delay = $this->makeDelay($params, $context, $actions, $indexes, $position);
                $results[] = ActionExecutionResult::success('delay', [
                    'delayedUntil' => $delay['at']->format(DATE_ATOM),
                ]);

                return ['results' => $results, 'delay' => $delay, 'error' => $error];
            }

            if ($type === 'branch') {
                if ($branchDepth >= self::MAX_BRANCH_DEPTH) {
                    $results[] = ActionExecutionResult::failed('branch', 'Branch nesting depth exceeded.');
                    $error ??= 'Branch nesting depth exceeded.';
                    continue;
                }

                $condition = $params['if'] ?? [];
                $matched = is_array($condition)
                    && $this->conditions->evaluate($condition, new ConditionContext(
                        entity: $context->entity,
                        before: $context->before,
                        after: $context->after,
                        event: $context->event,
                    ));

                $nestedActions = $matched
                    ? ($params['then'] ?? [])
                    : ($params['else'] ?? []);
                if (!is_array($nestedActions)) {
                    $nestedActions = [];
                }

                $nested = $this->executeActions($nestedActions, $context->withBranchDepth($branchDepth + 1), $branchDepth + 1);
                $nestedFailed = false;
                foreach ($nested['results'] as $nestedResult) {
                    if ($nestedResult->status === ActionExecutionResult::STATUS_FAILED) {
                        $nestedFailed = true;

                        break;
                    }
                }
                $branchResult = ($nestedFailed
                    ? ActionExecutionResult::failed('branch', $nested['error'] ?? 'Branch action failed.')
                    : ActionExecutionResult::success('branch', ['matched' => $matched])
                )->withNested($nested['results']);
                $results[] = $branchResult;
                $error ??= $nested['error'];

                if ($nested['delay'] !== null) {
                    $segments = $nested['delay']['segments'];
                    $remaining = array_slice($indexes, $position + 1);
                    if ($remaining !== []) {
                        $segments[] = ['ruleId' => $context->ruleId, 'actions' => $this->sliceActions($actions, $remaining)];
                    }

                    return ['results' => $results, 'delay' => [
                        'at' => $nested['delay']['at'],
                        'segments' => $segments,
                    ], 'error' => $error];
                }

                continue;
            }

            if ($type === 'run_rule') {
                $targetRuleId = isset($params['ruleId']) ? (int) $params['ruleId'] : 0;
                if ($targetRuleId < 1) {
                    $results[] = ActionExecutionResult::failed('run_rule', 'ruleId is required.');
                    $error ??= 'ruleId is required.';
                    continue;
                }

                $target = $this->rules->findById($targetRuleId);
                if ($target === null) {
                    $results[] = ActionExecutionResult::failed('run_rule', sprintf('Rule %d not found.', $targetRuleId));
                    $error ??= sprintf('Rule %d not found.', $targetRuleId);
                    continue;
                }

                if ($target->getEntity() !== $context->entity) {
                    $results[] = ActionExecutionResult::failed(
                        'run_rule',
                        'Target rule belongs to another entity.',
                    );
                    $error ??= 'Target rule belongs to another entity.';
                    continue;
                }

                $nestedRequest = new ExecutionRequest(
                    entity: $target->getEntity(),
                    event: $target->getEvent(),
                    entityId: $context->entityId,
                    legalEntityId: $context->legalEntityId,
                    before: $context->before,
                    after: $context->after,
                    eventVersion: 1,
                    triggeredByType: $context->triggeredByType,
                    triggeredByUserId: $context->actorId,
                    jobId: $context->jobId,
                    ruleId: $targetRuleId,
                    causationChain: $context->causationChain,
                    dryRun: $context->dryRun,
                    resumed: true,
                    deadline: $context->deadline,
                );
                $nestedResult = $this->executeRule($target, $nestedRequest, true);
                $runRuleOutput = [
                    'ruleId' => $targetRuleId,
                    'result' => $nestedResult->toArray(),
                ];
                $results[] = $nestedResult->status === CrmAutomationLogStatus::Failed
                    ? ActionExecutionResult::failed('run_rule', 'Target rule failed.', 0)
                    : ActionExecutionResult::success('run_rule', $runRuleOutput);
                if ($nestedResult->status === CrmAutomationLogStatus::Failed) {
                    $error ??= 'Target rule failed.';
                }

                continue;
            }

            if (!$this->executor->supports($type)) {
                $results[] = ActionExecutionResult::failed($type, sprintf('Unsupported action "%s".', $type));
                $error ??= sprintf('Unsupported action "%s".', $type);
                continue;
            }

            $actionResult = $this->executor->execute($type, $params, $context);
            $results[] = $actionResult;
            if ($actionResult->status === ActionExecutionResult::STATUS_FAILED) {
                $error ??= $actionResult->error;
                continue;
            }

            if (isset($actionResult->output['snapshot']) && is_array($actionResult->output['snapshot'])) {
                $context = $context->withAfter($actionResult->output['snapshot']);
            }

            foreach ($actionResult->output as $key => $value) {
                if (is_string($key)) {
                    $context = $context->addOutput($key, $value);
                }
            }
        }

        return ['results' => $results, 'delay' => null, 'error' => $error];
    }

    /**
     * @param array<array-key, mixed> $params
     * @param array<array-key, mixed> $actions
     * @param list<array-key> $indexes
     * @return array{at: DateTimeImmutable, segments: list<array{ruleId: int, actions: array<array-key, mixed>}>}
     */
    private function makeDelay(
        array $params,
        ActionContext $context,
        array $actions,
        array $indexes,
        int $position,
    ): array {
        $minutes = (int) ($params['minutes'] ?? 0);
        $hours = (int) ($params['hours'] ?? 0);
        $days = (int) ($params['days'] ?? 0);
        $seconds = max(60, $minutes * 60 + $hours * 3600 + $days * 86400);
        $at = new DateTimeImmutable('+' . $seconds . ' seconds');

        $remainingIndexes = array_slice($indexes, $position + 1);
        $segments = [];
        if ($remainingIndexes !== []) {
            $segments[] = [
                'ruleId' => $context->ruleId,
                'actions' => $this->sliceActions($actions, $remainingIndexes),
            ];
        }

        return ['at' => $at, 'segments' => $segments];
    }

    /**
     * @param array<array-key, mixed> $actions
     * @param list<array-key> $indexes
     * @return list<array<array-key, mixed>>
     */
    private function sliceActions(array $actions, array $indexes): array
    {
        $result = [];
        foreach ($indexes as $index) {
            if (isset($actions[$index]) && is_array($actions[$index])) {
                $result[] = $actions[$index];
            }
        }

        return $result;
    }

    /**
     * @param array{at: DateTimeImmutable, segments: list<array{ruleId: int, actions: array<array-key, mixed>}>} $delay
     * @param list<int> $chain
     */
    private function reschedule(
        CrmAutomationRule $rule,
        ExecutionRequest $request,
        array $delay,
        array $chain,
    ): void {
        if ($delay['segments'] === []) {
            return;
        }

        $payload = [
            'entity' => $request->entity->value,
            'event' => $request->event->value,
            'entityId' => $request->entityId,
            'legalEntityId' => $request->legalEntityId,
            'before' => $request->before,
            'after' => $request->after,
            'eventVersion' => $request->eventVersion,
            'triggeredByType' => $request->triggeredByType->value,
            'triggeredByUserId' => $request->triggeredByUserId,
            'idempotencyKey' => $request->idempotencyKey,
            'causationChain' => $chain,
            'resumed' => true,
            'segments' => $delay['segments'],
        ];

        $this->jobs->enqueue(
            JobType::CrmAutomationRun,
            $payload,
            3,
            $delay['at'],
        );
    }

    /**
     * @param list<int> $chain
     */
    private function createLog(
        CrmAutomationRule $rule,
        ExecutionRequest $request,
        array $chain,
        bool $matched,
    ): CrmAutomationLog {
        $log = new CrmAutomationLog(
            ruleId: (int) $rule->getId(),
            entity: $rule->getEntity(),
            entityId: $request->entityId,
            event: $rule->getEvent(),
            status: CrmAutomationLogStatus::Failed,
            matchedConditions: $matched,
            actionsResult: [],
            causationChain: $chain,
            triggeredByType: $request->triggeredByType,
            triggeredByUserId: $request->triggeredByUserId,
            jobId: $request->jobId,
        );
        $this->logs->save($log);

        return $log;
    }

    /**
     * @param list<int> $chain
     */
    private function writeLog(
        CrmAutomationRule $rule,
        ExecutionRequest $request,
        RuleExecutionResult $result,
        array $chain,
    ): void {
        if ($request->dryRun) {
            return;
        }

        $log = new CrmAutomationLog(
            ruleId: (int) $rule->getId(),
            entity: $rule->getEntity(),
            entityId: $request->entityId,
            event: $rule->getEvent(),
            status: $result->status,
            matchedConditions: $result->matched,
            actionsResult: array_merge(
                $this->actionsToArray($result->actions),
                $result->skippedReason === null
                    ? []
                    : [['status' => 'skipped', 'reason' => $result->skippedReason]],
            ),
            causationChain: $chain,
            triggeredByType: $request->triggeredByType,
            triggeredByUserId: $request->triggeredByUserId,
            jobId: $request->jobId,
        );
        $this->logs->save($log);
    }

    /**
     * @param list<int> $chain
     */
    private function actionContext(
        CrmAutomationRule $rule,
        ExecutionRequest $request,
        array $chain,
        ?int $logId,
    ): ActionContext {
        return new ActionContext(
            ruleId: (int) $rule->getId(),
            entity: $rule->getEntity(),
            entityId: $request->entityId,
            event: $rule->getEvent(),
            legalEntityId: $request->legalEntityId,
            before: $request->before,
            after: $request->after,
            actorId: $request->triggeredByUserId ?? $rule->getCreatedByUserId(),
            triggeredByType: $request->triggeredByType,
            dryRun: $request->dryRun,
            causationChain: $chain,
            branchDepth: 0,
            jobId: $request->jobId,
            logId: $logId,
            deadline: $request->deadline,
            outputs: [],
            related: $this->relatedData($request, $rule),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function relatedData(ExecutionRequest $request, CrmAutomationRule $rule): array
    {
        $related = [
            'rule' => ['id' => (int) $rule->getId(), 'name' => $rule->getName()],
        ];

        $counterpartyId = isset($request->after['counterpartyId'])
            ? (int) $request->after['counterpartyId']
            : null;
        if ($counterpartyId !== null && $counterpartyId > 0) {
            $counterparty = $this->gateway->findCounterparty($counterpartyId);
            if ($counterparty !== null) {
                $related['counterparty'] = $counterparty;
            }
        } elseif (isset($request->after['counterpartyName']) && is_string($request->after['counterpartyName'])) {
            $related['counterparty'] = ['name' => $request->after['counterpartyName']];
        }

        $userId = $request->triggeredByUserId ?? $rule->getCreatedByUserId();
        $user = $this->gateway->findUser($userId);
        if ($user !== null) {
            $related['user'] = $user;
        }

        return $related;
    }

    /**
     * @param list<ActionExecutionResult> $results
     */
    private function aggregateStatus(array $results): CrmAutomationLogStatus
    {
        if ($results === []) {
            return CrmAutomationLogStatus::Success;
        }

        $failed = 0;
        $succeeded = 0;
        foreach ($results as $result) {
            if ($result->status === ActionExecutionResult::STATUS_FAILED) {
                $failed++;
            } elseif ($result->status === ActionExecutionResult::STATUS_SUCCESS) {
                $succeeded++;
            }
        }

        if ($failed === 0) {
            return CrmAutomationLogStatus::Success;
        }
        if ($succeeded === 0) {
            return CrmAutomationLogStatus::Failed;
        }

        return CrmAutomationLogStatus::Partial;
    }

    /**
     * @param list<ActionExecutionResult> $results
     * @return list<array<string, mixed>>
     */
    private function actionsToArray(array $results): array
    {
        return array_map(
            static fn(ActionExecutionResult $result): array => $result->toArray(),
            $results,
        );
    }

    private function hasHardFailure(ExecutionResult $result): bool
    {
        $failed = false;
        $succeeded = false;
        foreach ($result->rules as $rule) {
            if ($rule->status === CrmAutomationLogStatus::Failed) {
                $failed = true;
            } elseif ($rule->status === CrmAutomationLogStatus::Success || $rule->status === CrmAutomationLogStatus::Partial) {
                $succeeded = true;
            }
        }

        return $failed && !$succeeded;
    }
}
