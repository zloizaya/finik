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

namespace App\Shared\Module;

final readonly class ModuleDefinition
{
    /**
     * @param list<string> $backendModules
     * @param list<string> $frontendFeatures
     * @param list<string> $routePrefixes
     * @param list<string> $routeNames
     * @param list<string> $sections
     * @param list<string> $softDeps
     * @param list<string> $hardDeps
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $description,
        public string $group,
        public bool $core,
        public array $backendModules = [],
        public array $frontendFeatures = [],
        public array $routePrefixes = [],
        public array $routeNames = [],
        public array $sections = [],
        public array $softDeps = [],
        public array $hardDeps = [],
        public ?ModulePackageDefinition $package = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $package = $data['package'] ?? null;
        /** @var array<string, mixed>|null $package */
        $package = is_array($package) ? $package : null;

        return new self(
            key: (string) $data['key'],
            title: (string) $data['title'],
            description: (string) $data['description'],
            group: (string) $data['group'],
            core: (bool) $data['core'],
            backendModules: self::stringList($data['backendModules'] ?? []),
            frontendFeatures: self::stringList($data['frontendFeatures'] ?? []),
            routePrefixes: self::stringList($data['routePrefixes'] ?? []),
            routeNames: self::stringList($data['routeNames'] ?? []),
            sections: self::stringList($data['sections'] ?? []),
            softDeps: self::stringList($data['softDeps'] ?? []),
            hardDeps: self::stringList($data['hardDeps'] ?? []),
            package: $package === null ? null : ModulePackageDefinition::fromArray($package),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $enabled): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'description' => $this->description,
            'group' => $this->group,
            'enabled' => $enabled,
            'core' => $this->core,
            'softDeps' => $this->softDeps,
            'hardDeps' => $this->hardDeps,
            'package' => $this->package?->toArray(),
        ];
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $result[] = $item;
            }
        }

        return $result;
    }
}
