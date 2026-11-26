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

namespace App\Tests\Unit\Module;

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Module\Application\Service\ModuleRegistry;
use App\Module\Module\Application\Service\ModuleService;
use App\Module\Module\Domain\Entity\ModuleState;
use App\Module\Module\Domain\Exception\CoreModuleException;
use App\Module\Module\Domain\Exception\ModuleInUseException;
use App\Module\Module\Domain\Repository\ModuleStateRepositoryInterface;
use Codeception\Test\Unit;

final class ModuleServiceTest extends Unit
{
    /** @var array<string, array<string, mixed>> */
    private array $definitions = [
        'core' => [
            'key' => 'core',
            'title' => 'Ядро',
            'description' => '',
            'group' => 'Система',
            'core' => true,
            'backendModules' => [],
            'frontendFeatures' => [],
            'routePrefixes' => [],
            'routeNames' => [],
            'sections' => [],
            'softDeps' => [],
            'hardDeps' => [],
        ],
        'base' => [
            'key' => 'base',
            'title' => 'Базовый',
            'description' => '',
            'group' => 'Финансы',
            'core' => false,
            'backendModules' => [],
            'frontendFeatures' => [],
            'routePrefixes' => ['base'],
            'routeNames' => [],
            'sections' => [],
            'softDeps' => [],
            'hardDeps' => [],
        ],
        'child' => [
            'key' => 'child',
            'title' => 'Дочерний',
            'description' => '',
            'group' => 'Финансы',
            'core' => false,
            'backendModules' => [],
            'frontendFeatures' => [],
            'routePrefixes' => ['child'],
            'routeNames' => [],
            'sections' => [],
            'softDeps' => [],
            'hardDeps' => ['base'],
        ],
    ];

    private function service(ModuleStateRepositoryInterface $repository): ModuleService
    {
        $registry = new ModuleRegistry($this->definitions);
        $audit = $this->createMock(AuditServiceInterface::class);

        return new ModuleService($registry, $repository, $audit);
    }

    public function testMissingRowMeansEnabled(): void
    {
        $repository = $this->createMock(ModuleStateRepositoryInterface::class);
        $repository->method('findAll')->willReturn([]);

        $service = $this->service($repository);

        $this->assertTrue($service->isEnabled('base'));
        $this->assertTrue($service->isRouteAllowed('base/index'));
        $this->assertTrue($service->getEnabled()['base']);
    }

    public function testCoreModuleStaysEnabledEvenWithDisabledRow(): void
    {
        $repository = $this->createMock(ModuleStateRepositoryInterface::class);
        $repository->method('findAll')->willReturn(['core' => new ModuleState('core', false)]);

        $service = $this->service($repository);

        $this->assertTrue($service->isEnabled('core'));
        $this->assertTrue($service->getEnabled()['core']);
    }

    public function testDisablingCoreModuleIsRejected(): void
    {
        $repository = $this->createMock(ModuleStateRepositoryInterface::class);
        $service = $this->service($repository);

        $this->expectException(CoreModuleException::class);
        $service->setEnabled('core', false);
    }

    public function testDisablingRequiredModuleIsRejected(): void
    {
        $repository = $this->createMock(ModuleStateRepositoryInterface::class);
        $repository->method('findAll')->willReturn([
            'base' => new ModuleState('base', true),
            'child' => new ModuleState('child', true),
        ]);
        $service = $this->service($repository);

        $this->expectException(ModuleInUseException::class);
        $service->setEnabled('base', false);
    }

    public function testTogglePersistsState(): void
    {
        $state = new ModuleState('child', true);
        $repository = $this->createMock(ModuleStateRepositoryInterface::class);
        $repository->method('findAll')->willReturn(['child' => $state]);
        $repository->method('findByKey')->willReturn($state);
        $repository->expects($this->once())->method('save')->with($state);

        $service = $this->service($repository);
        $service->setEnabled('child', false, 7);

        $this->assertFalse($state->isEnabled());
        $this->assertSame(7, $state->getUpdatedBy());
    }

    public function testSyncCreatesOnlyMissingRows(): void
    {
        $repository = $this->createMock(ModuleStateRepositoryInterface::class);
        $repository->method('findAll')->willReturn(['core' => new ModuleState('core', true)]);
        $repository->expects($this->exactly(2))->method('save');

        $service = $this->service($repository);

        $this->assertSame(2, $service->sync());
    }
}
