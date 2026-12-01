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

use App\Module\CrmAutomation\Application\Listener\CrmAutomationEventListener;
use App\Module\Job\Domain\Entity\Job;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobServiceInterface;
use App\Shared\Event\AutomationEvent;
use App\Shared\Module\RequiresModule;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

use function dirname;

/**
 * Слушатель автоматизации — только постановка job в очередь.
 */
final class CrmAutomationEventListenerTest extends Unit
{
    public function testEventIsEnqueuedAsCrmAutomationRunJob(): void
    {
        $job = $this->createMock(Job::class);
        $jobs = $this->createMock(JobServiceInterface::class);
        $jobs->expects(self::once())
            ->method('enqueue')
            ->with(
                JobType::CrmAutomationRun,
                self::callback(static function (array $payload): bool {
                    return $payload['entity'] === 'deal'
                        && $payload['event'] === 'deal.stage_changed'
                        && $payload['entityId'] === 42
                        && $payload['legalEntityId'] === 7
                        && $payload['eventVersion'] === 3
                        && $payload['before'] === ['stageId' => 1]
                        && $payload['after'] === ['stageId' => 2]
                        && $payload['idempotencyKey'] === 'event:deal.stage_changed:deal:42:3'
                        && $payload['causationChain'] === [];
                }),
                3,
            )
            ->willReturn($job);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $listener = new CrmAutomationEventListener($jobs, $logger);
        $listener($this->event());
    }

    public function testQueueFailureDoesNotBreakTheCallingRequest(): void
    {
        $jobs = $this->createMock(JobServiceInterface::class);
        $jobs->method('enqueue')->willThrowException(new RuntimeException('queue is down'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $listener = new CrmAutomationEventListener($jobs, $logger);
        $listener($this->event());
    }

    public function testListenerIsRegisteredForAutomationEventAndModuleGated(): void
    {
        $config = require dirname(__DIR__, 3) . '/config/common/events/crm-automation.php';
        self::assertSame(
            [CrmAutomationEventListener::class],
            $config[AutomationEvent::class] ?? null,
        );

        $attributes = (new ReflectionClass(CrmAutomationEventListener::class))
            ->getAttributes(RequiresModule::class);
        self::assertCount(1, $attributes);
        self::assertSame('crm-automation', $attributes[0]->newInstance()->moduleKey);
    }

    private function event(): AutomationEvent
    {
        return new AutomationEvent(
            entity: 'deal',
            event: 'deal.stage_changed',
            entityId: 42,
            legalEntityId: 7,
            before: ['stageId' => 1],
            after: ['stageId' => 2],
            eventVersion: 3,
            occurredAt: new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
        );
    }
}
