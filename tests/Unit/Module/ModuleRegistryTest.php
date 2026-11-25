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

use App\Module\Module\Application\Service\ModuleRegistry;
use Codeception\Test\Unit;

final class ModuleRegistryTest extends Unit
{
    /** @var array<string, array<string, mixed>> */
    private array $definitions;

    protected function _before(): void
    {
        /** @var array<string, array<string, mixed>> $definitions */
        $definitions = require dirname(__DIR__, 3) . '/config/common/modules.php';
        $this->definitions = $definitions;
    }

    public function testEveryDefinitionHasMatchingKeyAndCoreFlag(): void
    {
        foreach ($this->definitions as $key => $definition) {
            $this->assertSame($key, $definition['key']);
            $this->assertIsBool($definition['core']);
            $this->assertNotSame('', $definition['title']);
        }
    }

    public function testCoreModulesCannotBeOptional(): void
    {
        $registry = new ModuleRegistry($this->definitions);

        $this->assertTrue($registry->get('auth')?->core);
        $this->assertTrue($registry->get('transaction')?->core);
        $this->assertFalse($registry->get('counterparty')?->core);
        $this->assertFalse($registry->get('bank')?->core);
    }

    public function testRouteMappingUsesLongestPrefixAndExactNames(): void
    {
        $registry = new ModuleRegistry($this->definitions);

        $this->assertSame('counterparty', $registry->keyForRoute('counterparty/index'));
        $this->assertSame('deal', $registry->keyForRoute('deal-stage/update'));
        $this->assertSame('payment-execution', $registry->keyForRoute('payment-submission/view'));
        $this->assertSame('payment-schedule', $registry->keyForRoute('payment-calendar/index'));
        $this->assertSame('vat', $registry->keyForRoute('vat-invoice/index'));
        $this->assertNull($registry->keyForRoute('unknown/route'));
    }

    public function testHardDependenciesExistAndHaveNoCycles(): void
    {
        $registry = new ModuleRegistry($this->definitions);

        foreach ($registry->all() as $definition) {
            foreach ($definition->hardDeps as $dependency) {
                $this->assertNotNull(
                    $registry->get($dependency),
                    sprintf('Unknown hard dependency "%s" of "%s".', $dependency, $definition->key),
                );
            }
        }

        $visiting = [];
        $visited = [];
        $visit = function (string $key) use (&$visit, &$visiting, &$visited, $registry): void {
            if (isset($visited[$key])) {
                return;
            }
            $this->assertArrayNotHasKey($key, $visiting, 'Hard dependency cycle detected at ' . $key);

            $visiting[$key] = true;
            foreach ($registry->get($key)?->hardDeps ?? [] as $dependency) {
                $visit($dependency);
            }
            unset($visiting[$key]);
            $visited[$key] = true;
        };

        foreach ($registry->keys() as $key) {
            $visit($key);
        }
    }
}
