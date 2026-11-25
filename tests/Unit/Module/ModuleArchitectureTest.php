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

use function array_diff_key;
use function array_keys;
use function array_map;
use function array_values;
use function dirname;
use function implode;
use function sprintf;

/**
 * Блокирует появление новых нарушений границ модулей.
 *
 * Существующие нарушения зафиксированы в baseline и должны постепенно
 * устраняться в рамках Phase 4. Если нарушение исправлено, baseline нужно
 * обновить — тест сообщит об устаревшей записи.
 */
final class ModuleArchitectureTest extends Unit
{
    public function testNoNewArchitectureViolations(): void
    {
        $checker = new ModuleArchitectureChecker();
        $violations = $checker->check(dirname(__DIR__, 3) . '/src/Module');

        $actual = [];
        foreach ($violations as $violation) {
            $actual[$violation->signature()] = $violation;
        }

        /** @var array<string, bool> $baseline */
        $baseline = require dirname(__DIR__, 2) . '/_data/module-architecture-baseline.php';

        $new = array_diff_key($actual, $baseline);
        $stale = array_diff_key($baseline, $actual);

        $this->assertSame([], array_keys($new), sprintf(
            "New module boundary violations found:\n%s",
            implode("\n", array_map(
                static fn (ModuleArchitectureViolation $violation): string => $violation->describe(),
                array_values($new),
            )),
        ));

        $this->assertSame([], array_keys($stale), sprintf(
            "Architecture baseline contains stale entries. Remove them:\n%s",
            implode("\n", array_keys($stale)),
        ));
    }
}
