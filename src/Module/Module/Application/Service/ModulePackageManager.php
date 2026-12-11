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
use JsonException;
use RuntimeException;
use Throwable;

use function basename;
use function date;
use function dirname;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_link;
use function json_decode;
use function ksort;
use function mkdir;
use function preg_match;
use function realpath;
use function rmdir;
use function scandir;
use function sprintf;
use function str_ends_with;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function sys_get_temp_dir;
use function trim;
use function unlink;

/**
 * Ставит и снимает build-time пакеты: правит composer.json/package.json,
 * обновляет lock-файлы, генерирует артефакты и при необходимости собирает
 * и выкатывает образы.
 *
 * Remove по умолчанию удаляет исходники пакета; флаг --keep-sources
 * сохраняет каталог modules/backend/<key>. Данные в БД не удаляются.
 */
final readonly class ModulePackageManager
{
    /**
     * @param array<string, array<string, mixed>> $coreModules
     */
    public function __construct(
        private string $projectRoot,
        private ModuleManifestLoader $loader,
        private ModuleManifestGenerator $generator,
        private ModulePackageCommandRunnerInterface $runner,
        private array $coreModules,
    ) {
    }

    /**
     * @return array{operation: string, key: string, package: string, steps: list<string>}
     */
    public function installPlan(string $target): array
    {
        $manifest = $this->resolveForInstall($target);

        return [
            'operation' => 'install',
            'key' => $manifest->key,
            'package' => $manifest->packageName,
            'steps' => $this->installSteps($manifest),
        ];
    }

    /**
     * @return array{operation: string, key: string, package: string, steps: list<string>}
     */
    public function removePlan(string $target): array
    {
        $manifest = $this->resolve($target);

        return [
            'operation' => 'remove',
            'key' => $manifest->key,
            'package' => $manifest->packageName,
            'steps' => $this->removeSteps($manifest),
        ];
    }

    /**
     * @param (callable(string):void)|null $log
     * @return array{operation: string, key: string, package: string, tag: string, built: bool, deployed: bool}
     */
    public function install(string $target, ModulePackageOperationOptions $options, ?callable $log = null): array
    {
        $manifest = $this->resolveForInstall($target);
        $steps = $this->installSteps($manifest);

        if ($options->dryRun) {
            $this->log($log, sprintf('Dry-run: установка %s (%s)', $manifest->key, $manifest->packageName));
            foreach ($steps as $step) {
                $this->log($log, '  - ' . $step);
            }

            return [
                'operation' => 'install',
                'key' => $manifest->key,
                'package' => $manifest->packageName,
                'tag' => '',
                'built' => false,
                'deployed' => false,
            ];
        }

        $this->assertPackageNotCore($manifest);
        $this->restoreSources($manifest);
        $this->assertFrontendPackage($manifest);
        $backups = $this->backupFiles($this->managedFiles());

        try {
            $this->log($log, sprintf('Установка %s (%s)', $manifest->key, $manifest->packageName));
            $this->addComposerDependency($manifest);
            $this->runner->run(
                ['composer', 'update', $manifest->packageName, '--with-dependencies', '--no-interaction'],
                $this->projectRoot,
            );
            $this->log($log, 'Composer: зависимость установлена');

            if ($manifest->frontendPackage !== '') {
                $this->addFrontendDependency($manifest);
                $this->runner->run(['bun', 'install'], $this->projectRoot . '/frontend');
                $this->log($log, 'Bun: frontend-зависимость установлена');
            }

            $this->refreshGeneratedState($log);
            [$tag, $built, $deployed] = $this->finish($options, $log);

            return [
                'operation' => 'install',
                'key' => $manifest->key,
                'package' => $manifest->packageName,
                'tag' => $tag,
                'built' => $built,
                'deployed' => $deployed,
            ];
        } catch (Throwable $e) {
            $this->restoreFiles($backups);
            throw $e;
        }
    }

    /**
     * @param (callable(string):void)|null $log
     * @return array{operation: string, key: string, package: string, tag: string, built: bool, deployed: bool}
     */
    public function remove(string $target, ModulePackageOperationOptions $options, ?callable $log = null): array
    {
        $manifest = $this->resolve($target);
        $steps = $this->removeSteps($manifest);

        if ($options->dryRun) {
            $this->log($log, sprintf('Dry-run: удаление %s (%s)', $manifest->key, $manifest->packageName));
            foreach ($steps as $step) {
                $this->log($log, '  - ' . $step);
            }

            return [
                'operation' => 'remove',
                'key' => $manifest->key,
                'package' => $manifest->packageName,
                'tag' => '',
                'built' => false,
                'deployed' => false,
            ];
        }

        $this->assertPackageNotCore($manifest);
        $backups = $this->backupFiles($this->managedFiles());

        try {
            $this->log($log, sprintf('Удаление %s (%s)', $manifest->key, $manifest->packageName));
            $this->removeComposerDependency($manifest);
            $this->runner->run(
                ['composer', 'update', '--with-dependencies', '--no-interaction'],
                $this->projectRoot,
            );
            $this->log($log, 'Composer: зависимость удалена, lock обновлён');

            if ($manifest->frontendPackage !== '') {
                $this->removeFrontendDependency($manifest);
                $this->runner->run(['bun', 'install'], $this->projectRoot . '/frontend');
                $this->log($log, 'Bun: frontend-зависимость удалена');
            }

            if (!$options->keepSources) {
                $this->removeSources($manifest);
                $this->log($log, 'Исходники пакета удалены с хоста');
            }

            $this->refreshGeneratedState($log);
            [$tag, $built, $deployed] = $this->finish($options, $log);

            return [
                'operation' => 'remove',
                'key' => $manifest->key,
                'package' => $manifest->packageName,
                'tag' => $tag,
                'built' => $built,
                'deployed' => $deployed,
            ];
        } catch (Throwable $e) {
            $this->restoreFiles($backups);
            throw $e;
        }
    }

    private function resolve(string $target): ModuleManifest
    {
        $manifest = $this->find($target);
        if ($manifest !== null) {
            return $manifest;
        }

        throw new RuntimeException(sprintf(
            'Пакет "%s" не найден. Ожидается ключ модуля или Composer-имя из modules/backend/*.',
            $target,
        ));
    }

    /**
     * Для install допускаем пакет, который был удалён с диска предыдущим
     * remove: манифест и исходники восстанавливаются из git HEAD.
     */
    private function resolveForInstall(string $target): ModuleManifest
    {
        $manifest = $this->find($target);
        if ($manifest !== null) {
            return $manifest;
        }

        $manifest = $this->resolveFromGit($target);
        if ($manifest !== null) {
            return $manifest;
        }

        throw new RuntimeException(sprintf(
            'Пакет "%s" не найден ни на диске, ни в git HEAD. Ожидается ключ модуля или Composer-имя из modules/backend/*.',
            $target,
        ));
    }

    private function find(string $target): ?ModuleManifest
    {
        foreach ($this->loader->discoverAll() as $manifest) {
            if ($manifest->key === $target || $manifest->packageName === $target) {
                return $manifest;
            }
        }

        return null;
    }

    private function resolveFromGit(string $target): ?ModuleManifest
    {
        if (!is_dir($this->projectRoot . '/.git')) {
            return null;
        }

        $candidates = [];
        if (preg_match('/^[a-z][a-z0-9-]*$/', $target) === 1) {
            $candidates[] = 'modules/backend/' . $target . '/composer.json';
        }

        try {
            $tree = $this->runner->run(
                ['git', 'ls-tree', '-r', '--name-only', 'HEAD', '--', 'modules/backend'],
                $this->projectRoot,
            );
        } catch (Throwable) {
            return null;
        }

        foreach (explode("\n", $tree) as $path) {
            $path = trim($path);
            if ($path === '' || !str_ends_with($path, '/composer.json')) {
                continue;
            }
            if (!in_array($path, $candidates, true)) {
                $candidates[] = $path;
            }
        }

        $matches = [];
        foreach ($candidates as $path) {
            try {
                $json = $this->runner->run(
                    ['git', 'show', 'HEAD:' . $path],
                    $this->projectRoot,
                );
            } catch (Throwable) {
                continue;
            }

            try {
                $composer = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (!is_array($composer)) {
                continue;
            }
            /** @var array<string, mixed> $composer */
            $data = $composer['extra']['finik-module'] ?? null;
            if (!is_array($data)) {
                continue;
            }
            /** @var array<string, mixed> $data */

            $key = $data['key'] ?? null;
            $name = $composer['name'] ?? null;
            if ($key !== $target && $name !== $target) {
                continue;
            }

            $matches[] = ModuleManifest::fromArray($data, $composer, dirname($path));
        }

        if (count($matches) > 1) {
            throw new RuntimeException(sprintf('В git HEAD найдено несколько пакетов для "%s"', $target));
        }

        return $matches[0] ?? null;
    }

    private function restoreSources(ModuleManifest $manifest): void
    {
        if ($this->isLocalPath($manifest)) {
            $composerFile = $this->projectRoot . '/' . $manifest->packagePath . '/composer.json';
            if (!is_file($composerFile)) {
                $this->gitCheckout($manifest->packagePath);
            }
        }

        if ($manifest->frontendPath !== '') {
            $frontendPath = 'frontend/' . trim($manifest->frontendPath, '/');
            if (!is_file($this->projectRoot . '/' . $frontendPath . '/package.json')) {
                $this->gitCheckout($frontendPath);
            }
        }
    }

    private function gitCheckout(string $path): void
    {
        try {
            $this->runner->run(['git', 'checkout', 'HEAD', '--', $path], $this->projectRoot);
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Не удалось восстановить исходники ' . $path . ' из git: ' . $e->getMessage(),
                0,
                $e,
            );
        }
    }

    private function assertPackageNotCore(ModuleManifest $manifest): void
    {
        if (isset($this->coreModules[$manifest->key])) {
            throw new RuntimeException(sprintf(
                'Модуль %s входит в ядро и не может быть установлен или удалён как пакет.',
                $manifest->key,
            ));
        }
    }

    private function assertFrontendPackage(ModuleManifest $manifest): void
    {
        if ($manifest->frontendPackage === '') {
            return;
        }

        if ($manifest->frontendPath === '') {
            throw new RuntimeException(sprintf(
                'Модуль %s объявляет frontendPackage без frontendPath',
                $manifest->key,
            ));
        }

        $packageFile = 'frontend/' . trim($manifest->frontendPath, '/') . '/package.json';
        if (!is_file($this->projectRoot . '/' . $packageFile)) {
            throw new RuntimeException('Не найден frontend-пакет ' . $packageFile);
        }

        $package = $this->readJson($packageFile);
        $name = $package['name'] ?? null;
        if ($name !== $manifest->frontendPackage) {
            throw new RuntimeException(sprintf(
                'Frontend-пакет %s должен называться %s',
                $packageFile,
                $manifest->frontendPackage,
            ));
        }
    }

    /**
     * @return list<string>
     */
    private function installSteps(ModuleManifest $manifest): array
    {
        $steps = [];
        if ($this->isLocalPath($manifest)) {
            $steps[] = sprintf('Добавить path-репозиторий %s в composer.json', $manifest->packagePath);
        }
        $steps[] = sprintf('Добавить %s:%s в require composer.json', $manifest->packageName, $this->constraint($manifest));
        $steps[] = sprintf('Выполнить composer update %s --with-dependencies', $manifest->packageName);
        if ($manifest->frontendPackage !== '') {
            $steps[] = sprintf('Добавить %s:workspace:* в frontend/package.json', $manifest->frontendPackage);
            $steps[] = 'Выполнить bun install (обновит bun.lock)';
        }
        $steps[] = 'Выполнить composer yii-config-rebuild';
        $steps[] = 'Перегенерировать config/*.generated.php и frontend modules.generated.ts';
        $steps[] = 'Собрать образы finik-app и finik-frontend при --build';
        $steps[] = 'Выкатить образы и выполнить миграции при --deploy';

        return $steps;
    }

    /**
     * @return list<string>
     */
    private function removeSteps(ModuleManifest $manifest): array
    {
        $steps = [
            sprintf('Удалить %s из require composer.json', $manifest->packageName),
        ];
        if ($this->isLocalPath($manifest)) {
            $steps[] = sprintf('Удалить path-репозиторий %s из composer.json', $manifest->packagePath);
        }
        $steps[] = 'Выполнить composer update --with-dependencies (обновит composer.lock)';
        if ($manifest->frontendPackage !== '') {
            $steps[] = sprintf('Удалить %s из frontend/package.json', $manifest->frontendPackage);
            $steps[] = 'Выполнить bun install (обновит bun.lock)';
        }
        $steps[] = 'Выполнить composer yii-config-rebuild';
        $steps[] = 'Удалить исходники modules/backend/<key> и frontend-пакет (если не указан --keep-sources)';
        $steps[] = 'Перегенерировать артефакты; данные БД сохраняются';
        $steps[] = 'Собрать образы без пакета при --build';
        $steps[] = 'Выкатить образы без пакета при --deploy';

        return $steps;
    }

    private function isLocalPath(ModuleManifest $manifest): bool
    {
        return str_starts_with($manifest->packagePath, 'modules/backend/');
    }

    private function constraint(ModuleManifest $manifest): string
    {
        if (preg_match('/^(\d+)\.(\d+)\./', $manifest->packageVersion, $matches) === 1) {
            return '^' . $matches[1] . '.' . $matches[2];
        }

        return '*';
    }

    private function addComposerDependency(ModuleManifest $manifest): void
    {
        $composer = $this->readJson('composer.json');
        $repositories = $composer['repositories'] ?? [];
        if (!is_array($repositories)) {
            throw new RuntimeException('Поле repositories в composer.json должно быть объектом');
        }
        /** @var array<string, mixed> $repositories */

        if ($this->isLocalPath($manifest)) {
            $repositories[$this->repositoryKey($manifest)] = [
                'type' => 'path',
                'url' => $manifest->packagePath,
                'options' => ['symlink' => true],
            ];
            ksort($repositories);
        }
        $composer['repositories'] = $repositories;

        $require = $composer['require'] ?? [];
        if (!is_array($require)) {
            throw new RuntimeException('Поле require в composer.json должно быть объектом');
        }
        /** @var array<string, mixed> $require */
        $require[$manifest->packageName] = $this->constraint($manifest);
        ksort($require);
        $composer['require'] = $require;

        $this->writeJson('composer.json', $composer);
    }

    private function removeComposerDependency(ModuleManifest $manifest): void
    {
        $composer = $this->readJson('composer.json');

        $require = $composer['require'] ?? [];
        if (is_array($require)) {
            unset($require[$manifest->packageName]);
            $composer['require'] = $require;
        }

        $repositories = $composer['repositories'] ?? [];
        if (is_array($repositories) && $this->isLocalPath($manifest)) {
            $key = $this->repositoryKey($manifest);
            $url = $repositories[$key]['url'] ?? null;
            if ($key === 'finik-module-' . $manifest->key || $url === $manifest->packagePath) {
                unset($repositories[$key]);
            }
            $composer['repositories'] = $repositories;
        }

        $this->writeJson('composer.json', $composer);
    }

    private function repositoryKey(ModuleManifest $manifest): string
    {
        return 'finik-module-' . $manifest->key;
    }

    private function removeSources(ModuleManifest $manifest): void
    {
        $paths = [];
        if ($this->isLocalPath($manifest)) {
            $paths[] = $manifest->packagePath;
        }
        if ($manifest->frontendPath !== '') {
            $paths[] = 'frontend/' . trim($manifest->frontendPath, '/');
        }

        foreach ($paths as $relative) {
            $absolute = $this->projectRoot . '/' . $relative;
            if (!is_dir($absolute)) {
                continue;
            }
            $real = realpath($absolute);
            $root = realpath($this->projectRoot);
            if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Отказ удалять каталог вне проекта: ' . $absolute);
            }
            $this->removeDirectory($absolute);
        }
    }

    private function removeDirectory(string $directory): void
    {
        $entries = scandir($directory);
        if ($entries === false) {
            throw new RuntimeException('Не удалось прочитать каталог ' . $directory);
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $directory . '/' . $entry;
            if (is_link($path) || is_file($path)) {
                if (!unlink($path)) {
                    throw new RuntimeException('Не удалось удалить ' . $path);
                }
                continue;
            }
            if (is_dir($path)) {
                $this->removeDirectory($path);
            }
        }
        if (!rmdir($directory)) {
            throw new RuntimeException('Не удалось удалить каталог ' . $directory);
        }
    }

    private function addFrontendDependency(ModuleManifest $manifest): void
    {
        $package = $this->readJson('frontend/package.json');
        $dependencies = $package['dependencies'] ?? [];
        if (!is_array($dependencies)) {
            throw new RuntimeException('Поле dependencies в frontend/package.json должно быть объектом');
        }
        /** @var array<string, mixed> $dependencies */
        $dependencies[$manifest->frontendPackage] = 'workspace:*';
        ksort($dependencies);
        $package['dependencies'] = $dependencies;

        $this->writeJson('frontend/package.json', $package);
    }

    private function removeFrontendDependency(ModuleManifest $manifest): void
    {
        $package = $this->readJson('frontend/package.json');
        $dependencies = $package['dependencies'] ?? [];
        if (is_array($dependencies)) {
            unset($dependencies[$manifest->frontendPackage]);
            $package['dependencies'] = $dependencies;
        }

        $this->writeJson('frontend/package.json', $package);
    }

    /**
     * @param (callable(string):void)|null $log
     */
    private function refreshGeneratedState(?callable $log): void
    {
        $this->runner->run(['composer', 'yii-config-rebuild', '--no-interaction'], $this->projectRoot);
        $this->log($log, 'Конфигурация Yii пересобрана');

        foreach ($this->generator->generate() as $path => $content) {
            $absolute = $this->projectRoot . '/' . $path;
            if (!is_dir(dirname($absolute)) && !mkdir(dirname($absolute), 0775, true) && !is_dir(dirname($absolute))) {
                throw new RuntimeException('Не удалось создать директорию ' . dirname($absolute));
            }
            if (file_put_contents($absolute, $content) === false) {
                throw new RuntimeException('Не удалось записать ' . $absolute);
            }
        }
        $this->log($log, 'Модульные артефакты перегенерированы');
    }

    /**
     * @param (callable(string):void)|null $log
     * @return array{0: string, 1: bool, 2: bool}
     */
    private function finish(ModulePackageOperationOptions $options, ?callable $log): array
    {
        $tag = $options->tag !== '' ? $options->tag : 'modules-' . date('YmdHis');
        $built = false;
        $deployed = false;

        if ($options->build) {
            $this->buildImages($tag, $options, $log);
            $built = true;
        }

        if ($options->deploy) {
            $prebuilt = $options->tag !== '';
            if (!$built && !$prebuilt) {
                throw new RuntimeException('Для --deploy нужны образы: добавьте --build или укажите уже собранный --tag');
            }
            $this->deploy($tag, $options, $log);
            $deployed = true;
        }

        return [$tag, $built, $deployed];
    }

    /**
     * @param (callable(string):void)|null $log
     */
    private function buildImages(string $tag, ModulePackageOperationOptions $options, ?callable $log): void
    {
        $this->log($log, 'Сборка backend-образа ' . $options->appImage . ':' . $tag);
        $this->runner->run([
            'docker', 'build',
            '--file', 'docker/Dockerfile.prod',
            '--target', 'prod',
            '--pull',
            '--tag', $options->appImage . ':' . $tag,
            '.',
        ], $this->projectRoot);

        $this->log($log, 'Сборка frontend-образа ' . $options->frontendImage . ':' . $tag);
        $this->runner->run([
            'docker', 'build',
            '--file', 'frontend/Dockerfile',
            '--pull',
            '--build-arg', 'FINIK_API_URL=http://app:80',
            '--tag', $options->frontendImage . ':' . $tag,
            'frontend',
        ], $this->projectRoot);
    }

    /**
     * @param (callable(string):void)|null $log
     */
    private function deploy(string $tag, ModulePackageOperationOptions $options, ?callable $log): void
    {
        if ($options->host === '' || $options->sshKey === '' || $options->remoteDir === '') {
            throw new RuntimeException('Для --deploy нужны --host, --ssh-key и --remote-dir');
        }

        $tar = sys_get_temp_dir() . '/finik-modules-' . $tag . '.tar';
        $override = sys_get_temp_dir() . '/finik-modules-' . $tag . '.override.yaml';
        $remoteTar = '/tmp/' . basename($tar);
        $remoteOverride = '/tmp/' . basename($override);

        $this->log($log, 'Экспорт образов в ' . $tar);
        $this->runner->run([
            'docker', 'save',
            '--output', $tar,
            $options->appImage . ':' . $tag,
            $options->frontendImage . ':' . $tag,
        ], $this->projectRoot);

        file_put_contents($override, "services:\n  app:\n    pull_policy: never\n  frontend:\n    pull_policy: never\n  migrate:\n    pull_policy: never\n");

        $remote = $options->sshUser . '@' . $options->host;
        $ssh = ['ssh', '-i', $options->sshKey, '-o', 'BatchMode=yes', $remote];
        $scp = ['scp', '-i', $options->sshKey, '-o', 'BatchMode=yes'];

        try {
            $this->log($log, 'Передача образов на ' . $options->host);
            $this->runner->run([...$scp, $tar, $remote . ':' . $remoteTar]);
            $this->runner->run([...$scp, $override, $remote . ':' . $remoteOverride]);

            $this->log($log, 'Загрузка образов и запуск compose');
            $remoteCommand = sprintf(
                'docker load -i %s && cd %s && IMAGE=%s IMAGE_TAG=%s FRONTEND_IMAGE=%s FRONTEND_IMAGE_TAG=%s docker compose -f %s -f %s up -d --remove-orphans && curl -fsS %s',
                $this->shellQuote($remoteTar),
                $this->shellQuote($options->remoteDir),
                $this->shellQuote($options->appImage),
                $this->shellQuote($tag),
                $this->shellQuote($options->frontendImage),
                $this->shellQuote($tag),
                $this->shellQuote($options->compose),
                $this->shellQuote($remoteOverride),
                $this->shellQuote($options->healthUrl),
            );
            $this->runner->run([...$ssh, $remoteCommand]);

            $this->log($log, 'Деплой завершён, health-check пройден');
        } finally {
            if (is_file($tar)) {
                unlink($tar);
            }
            if (is_file($override)) {
                unlink($override);
            }
        }
    }

    private function shellQuote(string $value): string
    {
        return "'" . str_replace("'", "'\\''", $value) . "'";
    }

    /**
     * @return list<string>
     */
    private function managedFiles(): array
    {
        return [
            'composer.json',
            'composer.lock',
            'frontend/package.json',
            'frontend/bun.lock',
        ];
    }

    /**
     * @param list<string> $files
     * @return array<string, string|null>
     */
    private function backupFiles(array $files): array
    {
        $backups = [];
        foreach ($files as $file) {
            $absolute = $this->projectRoot . '/' . $file;
            $backups[$file] = is_file($absolute) ? (string) file_get_contents($absolute) : null;
        }

        return $backups;
    }

    /**
     * @param array<string, string|null> $backups
     */
    private function restoreFiles(array $backups): void
    {
        foreach ($backups as $file => $content) {
            $absolute = $this->projectRoot . '/' . $file;
            if ($content === null) {
                if (is_file($absolute)) {
                    unlink($absolute);
                }
                continue;
            }
            file_put_contents($absolute, $content);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $relativePath): array
    {
        $absolute = $this->projectRoot . '/' . $relativePath;
        $json = file_get_contents($absolute);
        if ($json === false) {
            throw new RuntimeException('Не удалось прочитать ' . $absolute);
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Некорректный JSON в ' . $absolute . ': ' . $e->getMessage(), 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('JSON-файл должен содержать объект: ' . $absolute);
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeJson(string $relativePath, array $data): void
    {
        $absolute = $this->projectRoot . '/' . $relativePath;
        $original = is_file($absolute) ? (string) file_get_contents($absolute) : '';
        $indent = $this->detectIndent($original);

        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
        if ($indent === 2) {
            $json = (string) preg_replace_callback(
                '/^( +)/m',
                static fn (array $matches): string => str_repeat(' ', intdiv(strlen($matches[1]), 2)),
                $json,
            );
        }

        if (file_put_contents($absolute, $json . "\n") === false) {
            throw new RuntimeException('Не удалось записать ' . $absolute);
        }
    }

    private function detectIndent(string $json): int
    {
        if (preg_match('/\n( +)"/', $json, $matches) === 1) {
            return strlen($matches[1]) >= 4 ? 4 : 2;
        }

        return 4;
    }

    /**
     * @param (callable(string):void)|null $log
     */
    private function log(?callable $log, string $message): void
    {
        if ($log !== null) {
            $log($message);
        }
    }
}
