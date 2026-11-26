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

use App\Module\Module\Application\Service\ModuleDoctor;
use App\Module\Module\Application\Service\ModuleRegistry;
use App\Module\Module\Domain\Entity\ModuleState;
use App\Module\Module\Domain\Repository\ModuleStateRepositoryInterface;
use App\Module\Module\Domain\ValueObject\ModuleDoctorIssue;
use App\Module\Module\Infrastructure\Architecture\ModuleArchitectureChecker;
use Codeception\Test\Unit;

use function array_map;
use function dirname;

final class ModuleDoctorTest extends Unit
{
    public function testDiagnoseReportsRegistryStateAndArchitectureIssues(): void
    {
        $registry = new ModuleRegistry([
            'auth' => [
                'title' => 'Auth',
                'description' => '',
                'group' => 'System',
                'core' => true,
            ],
            'a' => [
                'title' => 'A',
                'description' => '',
                'group' => 'Test',
                'core' => false,
                'hardDeps' => ['b'],
                'softDeps' => ['missing'],
            ],
            'b' => [
                'title' => 'B',
                'description' => '',
                'group' => 'Test',
                'core' => false,
                'hardDeps' => ['a'],
            ],
        ]);

        $states = [
            'auth' => new ModuleState('auth', false),
            'b' => new ModuleState('b', false),
            'ghost' => new ModuleState('ghost', true),
        ];

        $repository = $this->createMock(ModuleStateRepositoryInterface::class);
        $repository->method('findAll')->willReturn($states);

        $doctor = new ModuleDoctor($registry, $repository, new ModuleArchitectureChecker());
        $report = $doctor->diagnose(dirname(__DIR__, 2) . '/_data/architecture/Module');

        $codes = array_map(
            static fn (ModuleDoctorIssue $issue): string => $issue->code,
            $report->issues,
        );

        $this->assertContains('unknown_soft_dependency', $codes);
        $this->assertContains('hard_dependency_cycle', $codes);
        $this->assertContains('core_module_disabled', $codes);
        $this->assertContains('hard_dependency_disabled', $codes);
        $this->assertContains('module_state_missing', $codes);
        $this->assertContains('module_state_orphan', $codes);
        $this->assertContains('architecture_boundary', $codes);
        $this->assertTrue($report->hasErrors());
    }

    public function testHealthyRegistryHasNoIssues(): void
    {
        $registry = new ModuleRegistry([
            'beta' => [
                'title' => 'Beta',
                'description' => '',
                'group' => 'Test',
                'core' => true,
            ],
        ]);

        $repository = $this->createMock(ModuleStateRepositoryInterface::class);
        $repository->method('findAll')->willReturn(['beta' => new ModuleState('beta', true)]);

        $doctor = new ModuleDoctor($registry, $repository, new ModuleArchitectureChecker());
        $report = $doctor->diagnose(dirname(__DIR__, 2) . '/_data/architecture/Module/Beta');

        $this->assertSame([], $report->issues);
        $this->assertFalse($report->hasErrors());
    }
}
