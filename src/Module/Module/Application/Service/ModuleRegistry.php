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

use App\Shared\Module\ModuleDefinition;
use App\Shared\Module\ModuleRegistryInterface;
use InvalidArgumentException;

final readonly class ModuleRegistry implements ModuleRegistryInterface
{
    /**
     * @var array<string, ModuleDefinition>
     */
    private array $modules;

    /**
     * @var array<string, string>
     */
    private array $routePrefixes;

    /**
     * @var array<string, string>
     */
    private array $routeNames;

    /**
     * @param array<string, array<string, mixed>> $modules
     */
    public function __construct(array $modules)
    {
        $definitions = [];
        $routePrefixes = [];
        $routeNames = [];

        foreach ($modules as $key => $data) {
            $definition = ModuleDefinition::fromArray(['key' => $key, ...$data]);
            $definitions[$definition->key] = $definition;

            foreach ($definition->routePrefixes as $prefix) {
                if (isset($routePrefixes[$prefix]) && $routePrefixes[$prefix] !== $definition->key) {
                    throw new InvalidArgumentException(sprintf(
                        'Route prefix "%s" is claimed by modules "%s" and "%s".',
                        $prefix,
                        $routePrefixes[$prefix],
                        $definition->key,
                    ));
                }
                $routePrefixes[$prefix] = $definition->key;
            }

            foreach ($definition->routeNames as $routeName) {
                $routeNames[$routeName] = $definition->key;
            }
        }

        $this->modules = $definitions;
        $this->routePrefixes = $routePrefixes;
        $this->routeNames = $routeNames;
    }

    /**
     * @return array<string, ModuleDefinition>
     */
    public function all(): array
    {
        return $this->modules;
    }

    public function get(string $key): ?ModuleDefinition
    {
        return $this->modules[$key] ?? null;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->modules);
    }

    public function keyForRoute(string $routeName): ?string
    {
        if (isset($this->routeNames[$routeName])) {
            return $this->routeNames[$routeName];
        }

        $separator = strpos($routeName, '/');
        $prefix = $separator === false ? $routeName : substr($routeName, 0, $separator);

        return $this->routePrefixes[$prefix] ?? null;
    }
}
