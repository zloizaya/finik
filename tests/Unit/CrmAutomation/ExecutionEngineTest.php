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

namespace App\Tests\Unit\CrmAutomation;

use App\Module\CrmAutomation\Application\Condition\ConditionEngine;
use App\Module\CrmAutomation\Application\Execution\CrmAutomationExecutionService;
use App\Module\CrmAutomation\Domain\Action\ActionContext;
use App\Module\CrmAutomation\Domain\Action\ActionExecutionResult;
use App\Module\CrmAutomation\Domain\Action\ActionExecutorInterface;
use App\Module\CrmAutomation\Domain\Action\ActionValidatorInterface;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationLogStatus;
use App\Module\CrmAutomation\Domain\Execution\ExecutionRequest;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationIdempotencyRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationLogRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRuleRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRunOnceRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationEntityGatewayInterface;
use App\Module\Job\Domain\Repository\JobRepositoryInterface;
use Codeception\Test\Unit;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * Recursion guard, runOnce и изоляция действий в движке исполнения.
 */
final class ExecutionEngineTest extends Unit
{
    public function testRunRuleRepeatedInChainIsSkippedByRecursionGuard(): void
    {
        $rule = $this->rule(5, [
            ['type' => 'run_rule', 'params' => ['ruleId' => 5]],
        ]);
        $service = $this->service($rule);

        $result = $service->execute($this->request(ruleId: 5));

        self::assertCount(1, $result->rules);
        $actions = $result->rules[0]->actions;
        self::assertCount(1, $actions);
        $nested = $actions[0]->output['result'] ?? [];
        self::assertSame('recursion_guard', $nested['skippedReason'] ?? null);
    }

    public function testOneFailedActionMakesOverallStatusPartial(): void
    {
        $rule = $this->rule(6, [
            ['type' => 'ok', 'params' => []],
            ['type' => 'fail', 'params' => []],
        ]);
        $service = $this->service($rule, new IsolatingExecutor());

        $result = $service->execute($this->request(ruleId: 6));

        self::assertSame(CrmAutomationLogStatus::Partial, $result->rules[0]->status);
        self::assertSame(ActionExecutionResult::STATUS_SUCCESS, $result->rules[0]->actions[0]->status);
        self::assertSame(ActionExecutionResult::STATUS_FAILED, $result->rules[0]->actions[1]->status);
    }

    public function testRunOnceRuleIsSkippedOnSecondMatch(): void
    {
        $rule = $this->rule(7, [['type' => 'ok', 'params' => []]], runOnce: true);
        $runOnce = $this->createMock(CrmAutomationRunOnceRepositoryInterface::class);
        $runOnce->method('exists')->willReturn(true);
        $service = $this->service($rule, runOnce: $runOnce);

        $result = $service->execute($this->request(ruleId: 7));

        self::assertSame(CrmAutomationLogStatus::Skipped, $result->rules[0]->status);
        self::assertSame('run_once', $result->rules[0]->skippedReason);
    }

    public function testCausationChainLimitIsRespected(): void
    {
        $rule = $this->rule(8, [['type' => 'ok', 'params' => []]]);
        $service = $this->service($rule);
        $chain = range(1, 25);

        $result = $service->execute($this->request(ruleId: 8, chain: $chain));

        self::assertSame(CrmAutomationLogStatus::Skipped, $result->rules[0]->status);
        self::assertSame('recursion_guard', $result->rules[0]->skippedReason);
    }

    /**
     * @param list<array<string, mixed>> $actions
     */
    private function rule(int $id, array $actions, bool $runOnce = false): CrmAutomationRule
    {
        $rule = new CrmAutomationRule(
            name: 'Rule ' . $id,
            entity: 'deal',
            event: 'deal.created',
            conditions: [],
            actions: $actions,
            createdByUserId: 1,
            runOnce: $runOnce,
        );

        $property = new ReflectionProperty(CrmAutomationRule::class, 'id');
        $property->setValue($rule, $id);

        return $rule;
    }

    /**
     * @param list<int> $chain
     */
    private function request(int $ruleId, array $chain = []): ExecutionRequest
    {
        return new ExecutionRequest(
            entity: CrmAutomationEntity::Deal,
            event: CrmAutomationEvent::DealCreated,
            entityId: 42,
            legalEntityId: 1,
            before: [],
            after: ['id' => 42, 'amount' => 100],
            ruleId: $ruleId,
            causationChain: $chain,
        );
    }

    private function service(
        CrmAutomationRule $rule,
        ?ActionExecutorInterface $executor = null,
        ?CrmAutomationRunOnceRepositoryInterface $runOnce = null,
    ): CrmAutomationExecutionService {
        $rules = $this->createMock(CrmAutomationRuleRepositoryInterface::class);
        $rules->method('findById')->willReturn($rule);

        $logs = $this->createMock(CrmAutomationLogRepositoryInterface::class);
        if ($runOnce === null) {
            $runOnce = $this->createMock(CrmAutomationRunOnceRepositoryInterface::class);
            $runOnce->method('exists')->willReturn(false);
        }

        $idempotency = $this->createMock(CrmAutomationIdempotencyRepositoryInterface::class);
        $actionValidator = $this->createMock(ActionValidatorInterface::class);
        $gateway = $this->createMock(CrmAutomationEntityGatewayInterface::class);
        $gateway->method('findUser')->willReturn(null);
        $gateway->method('findCounterparty')->willReturn(null);
        $jobs = $this->createMock(JobRepositoryInterface::class);

        return new CrmAutomationExecutionService(
            $rules,
            $logs,
            $runOnce,
            $idempotency,
            new ConditionEngine(),
            $executor ?? new IsolatingExecutor(),
            $actionValidator,
            $gateway,
            $jobs,
            $this->createMock(LoggerInterface::class),
        );
    }
}

/**
 * Простой исполнитель: `ok` успешен, `fail` падает.
 */
final readonly class IsolatingExecutor implements ActionExecutorInterface
{
    public function supports(string $type): bool
    {
        return $type === 'ok' || $type === 'fail';
    }

    public function execute(string $type, array $params, ActionContext $context): ActionExecutionResult
    {
        return $type === 'fail'
            ? ActionExecutionResult::failed($type, 'boom')
            : ActionExecutionResult::success($type);
    }
}
