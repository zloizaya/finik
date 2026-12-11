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

namespace App\Tests\Unit\Auth;

use Codeception\Test\Unit;

use function file_get_contents;
use function glob;
use function preg_match_all;
use function sprintf;
use function substr_count;

/**
 * каждый роут в config/common/routes.php и в config/routes.php пакетов
 * обязан иметь имя (`->name(...)`), иначе AccessControlMiddleware отдаёт 500
 * (fail-closed). Смоук-тест ловит добавление безымянного роута до прогона
 * API-тестов.
 */
final class RoutesAreNamedTest extends Unit
{
    public function testEveryRouteHasName(): void
    {
        $root = dirname(__DIR__, 3);
        $routesFiles = [
            $root . '/config/common/routes.php',
            ...glob($root . '/modules/backend/*/config/routes.php') ?: [],
        ];

        foreach ($routesFiles as $routesFile) {
            $content = file_get_contents($routesFile);

            self::assertNotFalse($content, $routesFile . ' not found');

            $routeCount = substr_count($content, 'Route::');
            $nameCount = preg_match_all('/->name\(/', $content);

            self::assertGreaterThan(0, $routeCount, 'No Route:: found in ' . $routesFile);
            self::assertSame(
                $routeCount,
                $nameCount,
                sprintf(
                    '%s: Route:: count (%d) != ->name( count (%d): every route must be named',
                    $routesFile,
                    $routeCount,
                    $nameCount,
                ),
            );
        }
    }
}
