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

namespace App\Tests\Unit\Crm;

use App\Module\Crm\Application\Service\AmoImportRunner;
use App\Shared\Amo\Domain\Enum\AmoImportEntityType;
use Codeception\Test\Unit;

use function array_map;

/**
 * Набор сущностей и порядок загрузки общие для CLI и HTTP-эндпоинтов.
 */
final class AmoImportRunnerTest extends Unit
{
    public function testLoadTypesMatchConsoleDefaults(): void
    {
        $actual = array_map(
            static fn(AmoImportEntityType $type): string => $type->value,
            AmoImportRunner::loadTypes(),
        );

        $this->assertSame([
            'pipelines',
            'custom_fields',
            'tags',
            'companies',
            'contacts',
            'leads',
            'tasks',
            'notes',
            'calls',
            'events',
            'unsorted',
            'customers',
            'catalogs',
            'catalog_elements',
        ], $actual);
    }
}
