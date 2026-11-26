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

use App\Module\Module\Domain\ValueObject\ModuleArchitectureViolation;
use App\Module\Module\Infrastructure\Architecture\ModuleArchitectureChecker;
use Codeception\Test\Unit;

use function array_map;
use function dirname;
use function sort;

final class ModuleArchitectureCheckerTest extends Unit
{
    public function testFindsOnlyBoundaryViolations(): void
    {
        $checker = new ModuleArchitectureChecker();
        $violations = $checker->check(dirname(__DIR__, 2) . '/_data/architecture/Module');

        $actual = array_map(
            static fn (ModuleArchitectureViolation $violation): string => $violation->layer
                . '|' . $violation->module
                . '|' . $violation->importedClass,
            $violations,
        );
        sort($actual);

        $this->assertSame([
            'Application|Alpha|App\\Module\\Beta\\Infrastructure\\Repository\\BetaRepository',
            'Domain|Alpha|App\\Module\\Beta\\Domain\\Entity\\Beta',
            'Infrastructure|Alpha|App\\Module\\Beta\\Infrastructure\\Repository\\BetaRepository',
        ], $actual);
    }
}
