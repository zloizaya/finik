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

namespace App\Module\Module\Domain\ValueObject;

use RuntimeException;

/**
 * Манифест устанавливаемого пакета модуля.
 *
 * Читается из composer.json пакета, секция extra.finik-module. Манифест —
 * единственный источник данных для генерации реестра модулей, миграций,
 * консольных команд и фронтенд-манифеста.
 */
final readonly class ModuleManifest
{
    /**
     * @param list<string> $frontendFeatures
     * @param list<string> $routePrefixes
     * @param list<string> $routeNames
     * @param list<string> $sections
     * @param list<string> $softDeps
     * @param list<string> $hardDeps
     * @param list<string> $slots
     * @param array<string, string> $commands
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $description,
        public string $group,
        public bool $core,
        public string $packageName,
        public string $packageVersion,
        public string $packageRef,
        public string $packagePath,
        public string $backendModule,
        public string $frontendPackage,
        public string $frontendPath,
        /** @var list<string> */
        public array $frontendFeatures,
        public array $routePrefixes,
        public array $routeNames,
        public array $sections,
        public array $softDeps,
        public array $hardDeps,
        public array $slots,
        public array $commands,
        public string $migrationsDirectory,
        public string $backendPath,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $composer
     */
    public static function fromArray(array $data, array $composer, string $packagePath): self
    {
        $key = trim((string) ($data['key'] ?? ''));
        if ($key === '' || preg_match('/^[a-z][a-z0-9-]*$/', $key) !== 1) {
            throw new RuntimeException(sprintf(
                'Некорректный ключ модуля "%s" в %s/composer.json',
                $key,
                $packagePath,
            ));
        }

        $commands = [];
        foreach (($data['commands'] ?? []) as $name => $class) {
            if (is_string($name) && $name !== '' && is_string($class) && $class !== '') {
                $commands[$name] = $class;
            }
        }

        return new self(
            key: $key,
            title: (string) ($data['title'] ?? $key),
            description: (string) ($data['description'] ?? ''),
            group: (string) ($data['group'] ?? 'Модули'),
            core: (bool) ($data['core'] ?? false),
            packageName: (string) ($composer['name'] ?? $packagePath),
            packageVersion: (string) ($composer['version'] ?? $data['version'] ?? 'dev'),
            packageRef: (string) ($data['ref'] ?? ''),
            packagePath: $packagePath,
            backendModule: (string) ($data['backendModule'] ?? ''),
            frontendPackage: (string) ($data['frontendPackage'] ?? ''),
            frontendPath: trim((string) ($data['frontendPath'] ?? ''), '/'),
            frontendFeatures: self::stringList($data['frontendFeatures'] ?? []),
            routePrefixes: self::stringList($data['routePrefixes'] ?? []),
            routeNames: self::stringList($data['routeNames'] ?? []),
            sections: self::stringList($data['sections'] ?? []),
            softDeps: self::stringList($data['softDeps'] ?? []),
            hardDeps: self::stringList($data['hardDeps'] ?? []),
            slots: self::stringList($data['slots'] ?? []),
            commands: $commands,
            migrationsDirectory: trim((string) ($data['migrations'] ?? 'migrations'), '/'),
            backendPath: trim((string) ($data['backendPath'] ?? 'src'), '/'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toDefinitionArray(): array
    {
        $package = [
            'name' => $this->packageName,
            'version' => $this->packageVersion,
            'ref' => $this->packageRef,
            'frontendPackage' => $this->frontendPackage,
            'slots' => $this->slots,
            'migrations' => $this->relativeMigrationsDirectory(),
        ];
        if ($this->frontendPath !== '') {
            $package['frontendPath'] = $this->frontendPath;
        }

        return [
            'key' => $this->key,
            'title' => $this->title,
            'description' => $this->description,
            'group' => $this->group,
            'core' => $this->core,
            'backendModules' => $this->backendModule !== '' ? [$this->backendModule] : [],
            'frontendFeatures' => $this->frontendFeatures,
            'routePrefixes' => $this->routePrefixes,
            'routeNames' => $this->routeNames,
            'sections' => $this->sections,
            'softDeps' => $this->softDeps,
            'hardDeps' => $this->hardDeps,
            'package' => $package,
        ];
    }

    public function relativeMigrationsDirectory(): string
    {
        $path = trim(str_replace('\\', '/', $this->packagePath), '/');
        $migrations = $this->migrationsDirectory !== '' ? $this->migrationsDirectory : 'migrations';

        return $path !== '' ? $path . '/' . $migrations : $migrations;
    }

    public function manifestHash(): string
    {
        return hash('sha256', json_encode($this->toDefinitionArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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
