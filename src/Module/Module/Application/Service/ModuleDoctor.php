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

namespace App\Module\Module\Application\Service;

use App\Module\Module\Domain\Entity\ModuleState;
use App\Module\Module\Domain\Repository\ModuleStateRepositoryInterface;
use App\Module\Module\Domain\ValueObject\ModuleDoctorIssue;
use App\Module\Module\Domain\ValueObject\ModuleDoctorReport;
use App\Module\Module\Infrastructure\Architecture\ModuleArchitectureChecker;
use App\Shared\Module\ModuleDefinition;
use App\Shared\Module\ModuleRegistryInterface;

use function array_keys;
use function array_pop;
use function array_search;
use function array_slice;
use function dirname;
use function implode;
use function is_dir;
use function sort;
use function sprintf;

/**
 * Диагностика реестра модулей, состояния в БД и архитектурных границ.
 */
final readonly class ModuleDoctor
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleStateRepositoryInterface $stateRepository,
        private ModuleArchitectureChecker $architectureChecker,
    ) {
    }

    public function diagnose(?string $sourceRoot = null): ModuleDoctorReport
    {
        $sourceRoot ??= dirname(__DIR__, 3);
        $definitions = $this->registry->all();
        $states = $this->stateRepository->findAll();
        $issues = [];

        foreach ($definitions as $definition) {
            foreach ($definition->hardDeps as $dependency) {
                if (!isset($definitions[$dependency])) {
                    $issues[] = new ModuleDoctorIssue(
                        ModuleDoctorIssue::SEVERITY_ERROR,
                        'unknown_dependency',
                        sprintf('Module "%s" requires unknown module "%s".', $definition->key, $dependency),
                    );
                }
            }

            foreach ($definition->softDeps as $dependency) {
                if (!isset($definitions[$dependency])) {
                    $issues[] = new ModuleDoctorIssue(
                        ModuleDoctorIssue::SEVERITY_WARNING,
                        'unknown_soft_dependency',
                        sprintf('Module "%s" references unknown optional module "%s".', $definition->key, $dependency),
                    );
                }
            }
        }

        foreach ($this->detectHardDependencyCycles($definitions) as $cycle) {
            $issues[] = new ModuleDoctorIssue(
                ModuleDoctorIssue::SEVERITY_ERROR,
                'hard_dependency_cycle',
                'Hard dependency cycle: ' . implode(' -> ', $cycle),
            );
        }

        foreach ($definitions as $definition) {
            if ($definition->core && !$this->isEnabled($definition->key, $states)) {
                $issues[] = new ModuleDoctorIssue(
                    ModuleDoctorIssue::SEVERITY_ERROR,
                    'core_module_disabled',
                    sprintf('Core module "%s" is disabled.', $definition->key),
                );
            }

            if (!$this->isEnabled($definition->key, $states)) {
                continue;
            }

            foreach ($definition->hardDeps as $dependency) {
                if (isset($definitions[$dependency]) && !$this->isEnabled($dependency, $states)) {
                    $issues[] = new ModuleDoctorIssue(
                        ModuleDoctorIssue::SEVERITY_ERROR,
                        'hard_dependency_disabled',
                        sprintf(
                            'Module "%s" is enabled but required module "%s" is disabled.',
                            $definition->key,
                            $dependency,
                        ),
                    );
                }
            }
        }

        foreach (array_keys($definitions) as $key) {
            if (!isset($states[$key])) {
                $issues[] = new ModuleDoctorIssue(
                    ModuleDoctorIssue::SEVERITY_WARNING,
                    'module_state_missing',
                    sprintf('Module "%s" has no module_states row. Run module:sync.', $key),
                );
            }
        }

        foreach ($states as $key => $state) {
            if (!isset($definitions[$key])) {
                $issues[] = new ModuleDoctorIssue(
                    ModuleDoctorIssue::SEVERITY_WARNING,
                    'module_state_orphan',
                    sprintf('module_states contains unknown module "%s".', $key),
                );
            }
        }

        if (!is_dir($sourceRoot)) {
            $issues[] = new ModuleDoctorIssue(
                ModuleDoctorIssue::SEVERITY_ERROR,
                'architecture_source_missing',
                sprintf('Architecture source root "%s" does not exist.', $sourceRoot),
            );
        } else {
            foreach ($this->architectureChecker->check($sourceRoot) as $violation) {
                $issues[] = new ModuleDoctorIssue(
                    ModuleDoctorIssue::SEVERITY_WARNING,
                    'architecture_boundary',
                    $violation->describe(),
                );
            }
        }

        return new ModuleDoctorReport($issues);
    }

    /**
     * @param array<string, ModuleState> $states
     */
    private function isEnabled(string $key, array $states): bool
    {
        return isset($states[$key]) ? $states[$key]->isEnabled() : true;
    }

    /**
     * @param array<string, ModuleDefinition> $definitions
     *
     * @return list<list<string>>
     */
    private function detectHardDependencyCycles(array $definitions): array
    {
        /** @var array<string, int> $state */
        $state = [];
        /** @var list<string> $path */
        $path = [];
        /** @var list<list<string>> $cycles */
        $cycles = [];
        /** @var array<string, bool> $seen */
        $seen = [];

        foreach (array_keys($definitions) as $key) {
            $this->visit($key, $definitions, $state, $path, $cycles, $seen);
        }

        return $cycles;
    }

    /**
     * @param array<string, ModuleDefinition> $definitions
     * @param array<string, int> $state
     * @param list<string> $path
     * @param list<list<string>> $cycles
     * @param array<string, bool> $seen
     */
    private function visit(
        string $key,
        array $definitions,
        array &$state,
        array &$path,
        array &$cycles,
        array &$seen,
    ): void {
        if (!isset($definitions[$key])) {
            return;
        }

        if (($state[$key] ?? 0) === 1) {
            $index = array_search($key, $path, true);
            $cycle = array_slice($path, $index === false ? 0 : $index);
            $cycle[] = $key;

            $cycleKeyParts = $cycle;
            sort($cycleKeyParts);
            $cycleKey = implode('|', $cycleKeyParts);
            if (!isset($seen[$cycleKey])) {
                $seen[$cycleKey] = true;
                $cycles[] = $cycle;
            }

            return;
        }

        if (($state[$key] ?? 0) === 2) {
            return;
        }

        $state[$key] = 1;
        $path[] = $key;

        foreach ($definitions[$key]->hardDeps as $dependency) {
            $this->visit($dependency, $definitions, $state, $path, $cycles, $seen);
        }

        array_pop($path);
        $state[$key] = 2;
    }
}
