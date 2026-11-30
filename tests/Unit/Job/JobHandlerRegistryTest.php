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
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use App\Shared\Module\ModuleStateInterface;
use App\Shared\Module\RequiresModule;
use Codeception\Test\Unit;

final class JobHandlerRegistryTest extends Unit
{
    public function testModuleGatedHandlerStatusFollowsModuleState(): void
    {
        $modules = $this->createMock(ModuleStateInterface::class);
        $modules->method('isEnabled')->willReturnMap([
            ['bank', false],
            ['invoice', true],
        ]);

        $registry = new JobHandlerRegistry(
            [
                new BankGatedJobHandler(),
                new InvoiceGatedJobHandler(),
                new UngatedJobHandler(),
            ],
            $modules,
        );

        self::assertFalse($registry->isEnabled(JobType::BankStatementSync));
        self::assertTrue($registry->isEnabled(JobType::InvoiceOverdueDetection));
        self::assertTrue($registry->isEnabled(JobType::NotificationProcess));
    }

    public function testUnknownHandlerIsTreatedAsEnabled(): void
    {
        $modules = $this->createMock(ModuleStateInterface::class);
        $modules->expects(self::never())->method('isEnabled');

        $registry = new JobHandlerRegistry([], $modules);

        self::assertTrue($registry->isEnabled(JobType::PdfGenerate));
        self::assertFalse($registry->has(JobType::PdfGenerate));
    }
}

#[RequiresModule('bank')]
final class BankGatedJobHandler implements JobHandlerInterface
{
    public function getType(): JobType
    {
        return JobType::BankStatementSync;
    }

    public function handle(array $payload): array
    {
        return [];
    }
}

#[RequiresModule('invoice')]
final class InvoiceGatedJobHandler implements JobHandlerInterface
{
    public function getType(): JobType
    {
        return JobType::InvoiceOverdueDetection;
    }

    public function handle(array $payload): array
    {
        return [];
    }
}

final class UngatedJobHandler implements JobHandlerInterface
{
    public function getType(): JobType
    {
        return JobType::NotificationProcess;
    }

    public function handle(array $payload): array
    {
        return [];
    }
}
