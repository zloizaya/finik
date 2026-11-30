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

namespace App\Tests\Unit\Job;

use App\Module\Job\Application\Handler\JobHandlerRegistry;
use App\Module\Job\Application\Service\JobService;
use App\Module\Job\Domain\Entity\Job;
use App\Module\Job\Domain\Enum\JobStatus;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Repository\JobRepositoryInterface;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use App\Shared\Module\ModuleStateInterface;
use App\Shared\Module\RequiresModule;
use Codeception\Test\Unit;

final class JobServiceTest extends Unit
{
    public function testDisabledModuleJobCompletesWithoutHandlerCall(): void
    {
        $handler = new JobServiceDisabledHandler();
        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->with('bank')->willReturn(false);

        $repository = $this->createMock(JobRepositoryInterface::class);
        $job = new Job(JobType::BankStatementSync, ['accountId' => 1]);
        $repository->method('findById')->with(1)->willReturn($job);
        $repository->expects($this->exactly(2))->method('save')->with($job);

        $service = new JobService(
            $repository,
            new JobHandlerRegistry([$handler], $moduleState),
        );

        $result = $service->run(1);

        self::assertFalse($handler->called);
        self::assertSame(JobStatus::Done, $result->getStatus());
        self::assertSame(['skipped' => true, 'reason' => 'module_disabled'], $result->getResult());
    }

    public function testEnabledModuleJobRunsHandler(): void
    {
        $handler = new JobServiceEnabledHandler();
        $moduleState = $this->createMock(ModuleStateInterface::class);
        $moduleState->method('isEnabled')->with('bank')->willReturn(true);

        $repository = $this->createMock(JobRepositoryInterface::class);
        $job = new Job(JobType::BankStatementSync, ['accountId' => 2]);
        $repository->method('findById')->with(1)->willReturn($job);
        $repository->expects($this->exactly(2))->method('save')->with($job);

        $service = new JobService(
            $repository,
            new JobHandlerRegistry([$handler], $moduleState),
        );

        $result = $service->run(1);

        self::assertTrue($handler->called);
        self::assertSame(JobStatus::Done, $result->getStatus());
        self::assertSame(['handled' => true], $result->getResult());
    }
}

#[RequiresModule('bank')]
final class JobServiceDisabledHandler implements JobHandlerInterface
{
    public bool $called = false;

    public function getType(): JobType
    {
        return JobType::BankStatementSync;
    }

    public function handle(array $payload): array
    {
        $this->called = true;

        return ['handled' => true];
    }
}

#[RequiresModule('bank')]
final class JobServiceEnabledHandler implements JobHandlerInterface
{
    public bool $called = false;

    public function getType(): JobType
    {
        return JobType::BankStatementSync;
    }

    public function handle(array $payload): array
    {
        $this->called = true;

        return ['handled' => true];
    }
}
