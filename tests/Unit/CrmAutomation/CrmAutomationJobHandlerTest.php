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

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationLogStatus;
use App\Module\CrmAutomation\Domain\Execution\CrmAutomationExecutionServiceInterface;
use App\Module\CrmAutomation\Domain\Execution\ExecutionRequest;
use App\Module\CrmAutomation\Domain\Execution\ExecutionResult;
use App\Module\CrmAutomation\Domain\Execution\RuleExecutionResult;
use App\Module\Job\Application\Handler\CrmAutomationRunJobHandler;
use App\Module\Job\Application\Handler\JobHandlerRegistry;
use App\Module\Job\Domain\Enum\JobType;
use App\Shared\Module\ModuleStateInterface;
use App\Shared\Module\RequiresModule;
use Codeception\Test\Unit;
use ReflectionClass;

use function dirname;
use function file_get_contents;

/**
 * Job-обработчик `crm:automation:run` маппит payload в ExecutionRequest
 * и делегирует движку исполнения.
 */
final class CrmAutomationJobHandlerTest extends Unit
{
    public function testHandlerDelegatesToExecutionEngine(): void
    {
        $execution = $this->createMock(CrmAutomationExecutionServiceInterface::class);
        $execution->expects(self::once())
            ->method('execute')
            ->with(self::isInstanceOf(ExecutionRequest::class))
            ->willReturn(new ExecutionResult([
                new RuleExecutionResult(5, CrmAutomationLogStatus::Success, true),
            ]));

        $handler = new CrmAutomationRunJobHandler($execution);
        self::assertSame(JobType::CrmAutomationRun, $handler->getType());

        $result = $handler->handle([
            'entity' => 'deal',
            'event' => 'deal.created',
            'entityId' => 1,
            'legalEntityId' => 7,
            'before' => [],
            'after' => ['amount' => 100],
            'eventVersion' => 1,
            'idempotencyKey' => 'event:deal.created:deal:1:1',
            'causationChain' => [],
        ]);

        self::assertSame('done', $result['status']);
        self::assertSame(1, $result['matched']);
    }

    public function testInvalidPayloadFailsLoudlyForRetry(): void
    {
        $handler = new CrmAutomationRunJobHandler($this->createMock(CrmAutomationExecutionServiceInterface::class));
        $this->expectException(\InvalidArgumentException::class);

        $handler->handle(['entity' => 'unknown', 'event' => 'deal.created', 'entityId' => 1]);
    }

    public function testDisabledModuleStopsTheHandler(): void
    {
        $modules = $this->createMock(ModuleStateInterface::class);
        $modules->method('isEnabled')->willReturnMap([
            ['crm-automation', false],
        ]);

        $registry = new JobHandlerRegistry([
            new CrmAutomationRunJobHandler($this->createMock(CrmAutomationExecutionServiceInterface::class)),
        ], $modules);

        self::assertFalse($registry->isEnabled(JobType::CrmAutomationRun));
    }

    public function testHandlerIsWiredIntoTheJobRegistryConfiguration(): void
    {
        $config = file_get_contents(dirname(__DIR__, 3) . '/config/common/di/job.php');
        self::assertNotFalse($config);
        self::assertStringContainsString('CrmAutomationRunJobHandler::class', $config);

        $attributes = (new ReflectionClass(CrmAutomationRunJobHandler::class))
            ->getAttributes(RequiresModule::class);
        self::assertCount(1, $attributes);
        self::assertSame('crm-automation', $attributes[0]->newInstance()->moduleKey);
    }
}
