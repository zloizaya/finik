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

use App\Shared\Module\ModuleDefinition;
use Codeception\Test\Unit;

final class ModuleDefinitionTest extends Unit
{
    public function testParsesBuildTimePackageMetadata(): void
    {
        $definition = ModuleDefinition::fromArray([
            'key' => 'imbox',
            'title' => 'Imbox',
            'description' => 'Диалоги',
            'group' => 'Коммуникации',
            'core' => false,
            'package' => [
                'name' => 'finik/module-imbox',
                'version' => '0.1.0',
                'ref' => 'abc123',
                'frontendPackage' => '@finik/feature-imbox',
                'frontendPath' => 'packages/feature-imbox',
                'migrations' => 'modules/backend/imbox/migrations',
                'slots' => ['deal-detail', 'contact-detail'],
            ],
        ]);

        self::assertNotNull($definition->package);
        self::assertSame('finik/module-imbox', $definition->package->name);
        self::assertSame('0.1.0', $definition->package->version);
        self::assertSame('@finik/feature-imbox', $definition->package->frontendPackage);
        self::assertSame(['deal-detail', 'contact-detail'], $definition->package->slots);

        $payload = $definition->toArray(true);
        self::assertSame([
            'name' => 'finik/module-imbox',
            'version' => '0.1.0',
            'ref' => 'abc123',
            'frontendPackage' => '@finik/feature-imbox',
            'frontendPath' => 'packages/feature-imbox',
            'migrations' => 'modules/backend/imbox/migrations',
            'slots' => ['deal-detail', 'contact-detail'],
        ], $payload['package']);
    }

    public function testCoreModuleHasNoPackageMetadata(): void
    {
        $definition = ModuleDefinition::fromArray([
            'key' => 'auth',
            'title' => 'Аутентификация',
            'description' => 'Вход в систему',
            'group' => 'Система',
            'core' => true,
        ]);

        self::assertNull($definition->package);
        self::assertNull($definition->toArray(true)['package']);
    }
}
