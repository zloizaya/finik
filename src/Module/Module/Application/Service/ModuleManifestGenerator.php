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

use App\Module\Module\Domain\ValueObject\ModuleManifest;
use RuntimeException;

/**
 * Генерирует build-time артефакты из манифестов установленных пакетов.
 *
 * Генератор детерминирован: порядок ключей и строк стабилен, поэтому
 * `check` может сравнивать результат с файлами на диске.
 */
final readonly class ModuleManifestGenerator
{
    /**
     * @param array<string, array<string, mixed>> $coreModules
     * @param array<string, class-string> $coreCommands
     */
    public function __construct(
        private string $projectRoot,
        private ModuleManifestLoader $loader,
        private array $coreModules,
        private array $coreCommands = [],
    ) {
    }

    /**
     * @return array<string, string> path => content
     */
    public function generate(): array
    {
        $manifests = $this->loader->discover();
        $this->assertNoCoreCollisions($manifests);
        $this->assertNoRoutePrefixCollisions($manifests);
        $this->assertNoCommandCollisions($manifests);

        $modules = [];
        $migrations = [];
        $commands = [];
        $frontendPackages = [];
        $frontendModuleImports = [];
        $frontendModules = [];
        $lockModules = [];

        foreach ($manifests as $manifest) {
            $modules[$manifest->key] = $manifest->toDefinitionArray();

            $migrationsDirectory = $manifest->relativeMigrationsDirectory();
            if (is_dir($this->projectRoot . '/' . $migrationsDirectory)) {
                $migrations[] = $migrationsDirectory;
            }

            foreach ($manifest->commands as $name => $class) {
                $commands[$name] = $class;
            }

            if ($manifest->frontendPackage !== '') {
                $frontendPackages[] = $manifest->frontendPackage;
            }

            if ($manifest->frontendPath !== '') {
                if ($manifest->frontendPackage === '') {
                    throw new RuntimeException(sprintf(
                        'Модуль %s объявляет frontendPath "%s" без frontendPackage',
                        $manifest->key,
                        $manifest->frontendPath,
                    ));
                }
                if ($this->frontendPackageExists($manifest->frontendPath)) {
                    $frontendModuleImports[$manifest->key] = $manifest->frontendPackage;
                }
            }

            $frontendModules[] = [
                'key' => $manifest->key,
                'title' => $manifest->title,
                'group' => $manifest->group,
                'frontendPackage' => $manifest->frontendPackage,
                'frontendPath' => $manifest->frontendPath,
                'frontendFeatures' => $manifest->frontendFeatures,
                'slots' => $manifest->slots,
                'routePrefixes' => $manifest->routePrefixes,
            ];

            $lockModules[$manifest->key] = [
                'package' => $manifest->packageName,
                'version' => $manifest->packageVersion,
                'ref' => $manifest->packageRef,
                'hash' => $manifest->manifestHash(),
            ];
        }

        // Ядро тоже может поставлять frontend-пакеты (например, CRM Automation).
        // Такие модули не являются Composer-пакетами, поэтому попадают только
        // в реестр импортов, но не в modules.generated.ts и modules.lock.json.
        foreach ($this->coreModules as $key => $definition) {
            $frontendPath = trim((string) ($definition['frontendPath'] ?? ''), '/');
            if ($frontendPath === '') {
                continue;
            }

            $frontendPackage = trim((string) ($definition['frontendPackage'] ?? ''));
            if ($frontendPackage === '') {
                throw new RuntimeException(sprintf(
                    'Модуль "%s" из config/modules/core.php объявляет frontendPath "%s" без frontendPackage',
                    $key,
                    $frontendPath,
                ));
            }

            if ($this->frontendPackageExists($frontendPath)) {
                $frontendModuleImports[$key] = $frontendPackage;
            }
        }

        sort($migrations);
        ksort($commands);
        sort($frontendPackages);
        $frontendPackages = array_values(array_unique($frontendPackages));
        ksort($frontendModuleImports);
        usort($frontendModules, static fn (array $a, array $b): int => $a['key'] <=> $b['key']);
        ksort($lockModules);

        return [
            'config/modules/generated.php' => $this->phpFile($modules),
            'config/migrations.generated.php' => $this->phpFile($migrations),
            'config/console/commands.generated.php' => $this->phpFile($commands),
            'frontend/src/finik/modules.generated.ts' => $this->frontendFile($frontendModules),
            'frontend/src/finik/app/module-exports.generated.ts' => $this->frontendModuleExportsFile($frontendModuleImports),
            'frontend/transpile-packages.generated.json' => $this->jsonFile($frontendPackages),
            'modules.lock.json' => $this->jsonFile([
                'schema' => 1,
                'modules' => $lockModules,
            ]),
        ];
    }

    /**
     * @return list<string>
     */
    public function check(): array
    {
        $errors = [];
        foreach ($this->generate() as $path => $expected) {
            $absolute = $this->projectRoot . '/' . $path;
            if (!is_file($absolute)) {
                $errors[] = sprintf('%s отсутствует', $path);
                continue;
            }

            $actual = file_get_contents($absolute);
            if ($actual === false || $actual !== $expected) {
                $errors[] = sprintf('%s устарел; выполните bin/finik-modules generate', $path);
            }
        }

        return $errors;
    }

    /**
     * @return array{
     *     packages: list<array{
     *         key: string,
     *         package: string,
     *         version: string,
     *         ref: string,
     *         frontendPackage: string,
     *         frontendPath: string,
     *         migrations: string,
     *         commands: int
     *     }>,
     *     artifacts: list<string>,
     *     current: bool
     * }
     */
    public function status(): array
    {
        $manifests = $this->loader->discover();
        $this->assertNoCoreCollisions($manifests);
        $this->assertNoRoutePrefixCollisions($manifests);
        $this->assertNoCommandCollisions($manifests);

        $packages = [];
        foreach ($manifests as $manifest) {
            $packages[] = [
                'key' => $manifest->key,
                'package' => $manifest->packageName,
                'version' => $manifest->packageVersion,
                'ref' => $manifest->packageRef,
                'frontendPackage' => $manifest->frontendPackage,
                'frontendPath' => $manifest->frontendPath,
                'migrations' => $manifest->relativeMigrationsDirectory(),
                'commands' => count($manifest->commands),
            ];
        }

        $artifacts = $this->check();

        return [
            'packages' => $packages,
            'artifacts' => $artifacts,
            'current' => $artifacts === [],
        ];
    }

    /**
     * Проверяет, что найденные пакеты действительно подключены к проекту:
     * Composer path-репозиторий и require, frontend workspace-зависимость,
     * а сгенерированные артефакты актуальны.
     *
     * @return array{packages: int, errors: list<string>, ok: bool}
     */
    public function doctor(): array
    {
        $manifests = $this->loader->discoverAll();
        $this->assertNoCoreCollisions($manifests);
        $this->assertNoRoutePrefixCollisions($manifests);
        $this->assertNoCommandCollisions($manifests);

        $errors = $this->check();
        $composer = $this->readJsonFile('composer.json');
        /** @var array<string, mixed> $require */
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];
        /** @var array<string, mixed> $repositories */
        $repositories = is_array($composer['repositories'] ?? null) ? $composer['repositories'] : [];

        $frontend = $this->readJsonFile('frontend/package.json');
        /** @var array<string, mixed> $frontendDependencies */
        $frontendDependencies = is_array($frontend['dependencies'] ?? null) ? $frontend['dependencies'] : [];

        foreach ($manifests as $manifest) {
            if (!isset($require[$manifest->packageName])) {
                $errors[] = sprintf(
                    'Пакет %s не добавлен в require корневого composer.json',
                    $manifest->packageName,
                );
            }

            if (!$this->hasPathRepository($repositories, $manifest->packagePath)) {
                $errors[] = sprintf(
                    'Для пакета %s нет path-репозитория %s в composer.json',
                    $manifest->packageName,
                    $manifest->packagePath,
                );
            }

            if ($manifest->frontendPath !== '') {
                $errors = array_merge(
                    $errors,
                    $this->checkFrontendPackage(
                        $manifest->key,
                        $manifest->frontendPath,
                        $manifest->frontendPackage,
                        $frontendDependencies,
                    ),
                );
            }
        }

        foreach ($this->coreModules as $key => $definition) {
            $frontendPath = trim((string) ($definition['frontendPath'] ?? ''), '/');
            if ($frontendPath === '') {
                continue;
            }

            $frontendPackage = trim((string) ($definition['frontendPackage'] ?? ''));
            $errors = array_merge(
                $errors,
                $this->checkFrontendPackage($key, $frontendPath, $frontendPackage, $frontendDependencies),
            );
        }

        $errors = array_values(array_unique($errors));

        return [
            'packages' => count($manifests),
            'errors' => $errors,
            'ok' => $errors === [],
        ];
    }

    /**
     * @param array<string, mixed> $repositories
     */
    private function hasPathRepository(array $repositories, string $packagePath): bool
    {
        foreach ($repositories as $repository) {
            if (!is_array($repository)) {
                continue;
            }

            $url = $repository['url'] ?? null;
            if (!is_string($url)) {
                continue;
            }

            if (trim($url, '/') === trim($packagePath, '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $frontendDependencies
     *
     * @return list<string>
     */
    private function checkFrontendPackage(
        string $moduleKey,
        string $frontendPath,
        string $frontendPackage,
        array $frontendDependencies,
    ): array {
        $errors = [];
        $packageJson = 'frontend/' . trim($frontendPath, '/') . '/package.json';

        if (!is_file($this->projectRoot . '/' . $packageJson)) {
            return [sprintf(
                'Frontend-пакет модуля %s не найден: %s',
                $moduleKey,
                $packageJson,
            )];
        }

        $package = $this->readJsonFile($packageJson);
        $name = $package['name'] ?? null;
        $actualName = is_string($name) ? $name : '';
        if ($frontendPackage !== '' && $actualName !== $frontendPackage) {
            $errors[] = sprintf(
                'Frontend-пакет модуля %s называется "%s", ожидался "%s"',
                $moduleKey,
                $actualName,
                $frontendPackage,
            );
        }

        if ($frontendPackage !== '' && !isset($frontendDependencies[$frontendPackage])) {
            $errors[] = sprintf(
                'Frontend-пакет %s не добавлен в dependencies frontend/package.json',
                $frontendPackage,
            );
        }

        return $errors;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJsonFile(string $relativePath): array
    {
        $absolute = $this->projectRoot . '/' . $relativePath;
        if (!is_file($absolute)) {
            return [];
        }

        $content = file_get_contents($absolute);
        if ($content === false) {
            return [];
        }

        try {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!is_array($data)) {
            return [];
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return list<string>
     */
    public function plan(): array
    {
        $manifests = $this->loader->discoverAll();
        $this->assertNoCoreCollisions($manifests);
        $this->assertNoRoutePrefixCollisions($manifests);
        $this->assertNoCommandCollisions($manifests);

        $lines = [];
        foreach ($manifests as $manifest) {
            $lines[] = sprintf(
                '%s (%s %s) -> %s',
                $manifest->key,
                $manifest->packageName,
                $manifest->packageVersion,
                $manifest->relativeMigrationsDirectory(),
            );
        }

        if ($lines === []) {
            return ['Установленных пакетов с манифестом extra.finik-module нет.'];
        }

        return $lines;
    }

    /**
     * @param list<ModuleManifest> $manifests
     */
    private function assertNoCoreCollisions(array $manifests): void
    {
        foreach ($manifests as $manifest) {
            if (isset($this->coreModules[$manifest->key])) {
                throw new RuntimeException(sprintf(
                    'Модуль "%s" из %s уже объявлен в config/modules/core.php',
                    $manifest->key,
                    $manifest->packagePath,
                ));
            }
        }
    }

    /**
     * @param list<ModuleManifest> $manifests
     */
    private function assertNoRoutePrefixCollisions(array $manifests): void
    {
        /** @var array<string, string> $owners */
        $owners = [];
        foreach ($this->coreModules as $key => $definition) {
            $routePrefixes = $definition['routePrefixes'] ?? [];
            if (!is_array($routePrefixes)) {
                continue;
            }
            foreach ($routePrefixes as $prefix) {
                if (is_string($prefix)) {
                    $owners[$prefix] = 'core:' . $key;
                }
            }
        }

        foreach ($manifests as $manifest) {
            foreach ($manifest->routePrefixes as $prefix) {
                if (isset($owners[$prefix])) {
                    throw new RuntimeException(sprintf(
                        'Префикс маршрутов "%s" модуля %s уже занят модулем %s',
                        $prefix,
                        $manifest->key,
                        $owners[$prefix],
                    ));
                }
                $owners[$prefix] = $manifest->key;
            }
        }
    }

    /**
     * @param list<ModuleManifest> $manifests
     */
    private function assertNoCommandCollisions(array $manifests): void
    {
        /** @var array<string, string> $owners */
        $owners = [];
        foreach ($this->coreCommands as $name => $_class) {
            $owners[$name] = 'core';
        }

        foreach ($manifests as $manifest) {
            foreach ($manifest->commands as $name => $_class) {
                if (isset($owners[$name])) {
                    throw new RuntimeException(sprintf(
                        'Консольная команда "%s" модуля %s уже занята (%s)',
                        $name,
                        $manifest->key,
                        $owners[$name],
                    ));
                }
                $owners[$name] = 'пакет ' . $manifest->key;
            }
        }
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function phpFile(array $data): string
    {
        $export = var_export($data, true);
        $export = preg_replace('/[ \t]+$/m', '', $export) ?? $export;

        return "<?php\n\ndeclare(strict_types=1);\n\n"
            . "// Generated by bin/finik-modules. Do not edit manually.\n"
            . 'return ' . $export . ";\n";
    }

    /**
     * @param list<array<string, mixed>> $modules
     */
    private function frontendFile(array $modules): string
    {
        return "// Generated by bin/finik-modules. Do not edit manually.\n\n"
            . "export type InstalledModuleManifest = {\n"
            . "  key: string;\n"
            . "  title: string;\n"
            . "  group: string;\n"
            . "  frontendPackage: string;\n"
            . "  frontendPath: string;\n"
            . "  frontendFeatures: string[];\n"
            . "  slots: string[];\n"
            . "  routePrefixes: string[];\n"
            . "};\n\n"
            . 'export const INSTALLED_MODULES: InstalledModuleManifest[] = '
            . json_encode(
                $modules,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
            )
            . ";\n\n"
            . 'export const INSTALLED_MODULE_KEYS = INSTALLED_MODULES.map((module) => module.key);' . "\n";
    }

    /**
     * Build-time namespace registry for frontend module packages.
     *
     * В импорты попадают модули (пакетные и core) с frontendPath, для которых
     * реально установлен Bun-workspace-пакет. Если пакет отсутствует или не
     * имеет frontend-части, сгенерированный объект остаётся пустым и ядро
     * собирается без статической зависимости от пакета.
     *
     * @param array<string, string> $packages module key => package name
     */
    private function frontendModuleExportsFile(array $packages): string
    {
        $header = "// Generated by bin/finik-modules. Do not edit manually.\n\n";
        if ($packages === []) {
            return $header . "export const MODULE_EXPORTS = {};\n";
        }

        $imports = [];
        $entries = [];
        foreach ($packages as $key => $package) {
            // Ключ модуля валиден в composer-манифесте, но может содержать
            // дефис, поэтому для локального имени импорта оставляем только
            // буквы/цифры/подчёркивания и добавляем безопасный префикс.
            $identifier = 'module_' . (string) preg_replace('/[^a-zA-Z0-9_]/', '_', $key);
            $imports[] = sprintf(
                'import * as %s from %s;',
                $identifier,
                json_encode($package, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            );
            $entries[] = sprintf(
                '  %s: %s,',
                json_encode($key, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                $identifier,
            );
        }

        return $header
            . implode("\n", $imports) . "\n\n"
            . "export const MODULE_EXPORTS = {\n"
            . implode("\n", $entries) . "\n"
            . "};\n";
    }

    /**
     * Bun-workspace-пакет считается установленным, только если по указанному
     * в манифесте пути есть package.json. Так отсутствующий frontend-пакет
     * не ломает сборку ядра статическим импортом.
     */
    private function frontendPackageExists(string $frontendPath): bool
    {
        return is_file(
            $this->projectRoot . '/frontend/' . trim($frontendPath, '/') . '/package.json',
        );
    }

    private function jsonFile(mixed $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    }
}
