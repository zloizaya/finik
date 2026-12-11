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

use App\Module\Module\Application\Service\ModuleManifestGenerator;
use App\Module\Module\Application\Service\ModuleManifestLoader;
use App\Module\Module\Application\Service\ModulePackageCommandRunnerInterface;
use App\Module\Module\Application\Service\ModulePackageManager;
use App\Module\Module\Application\Service\ModulePackageOperationOptions;
use App\Module\Module\Infrastructure\Process\SymfonyProcessCommandRunner;
use Codeception\Test\Unit;
use RuntimeException;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_file;
use function json_decode;
use function json_encode;
use function mkdir;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function unlink;

use const JSON_THROW_ON_ERROR;

final class ModulePackageManagerTest extends Unit
{
    private string $root;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/finik-package-manager-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/config/modules', 0775, true);
        file_put_contents(
            $this->root . '/config/modules/core.php',
            "<?php\nreturn ['auth' => ['routePrefixes' => ['auth']]];\n",
        );
        mkdir($this->root . '/modules/backend/uis', 0775, true);
        file_put_contents(
            $this->root . '/modules/backend/uis/composer.json',
            json_encode([
                'name' => 'finik/module-uis',
                'version' => '0.1.0',
                'extra' => [
                    'finik-module' => [
                        'key' => 'uis',
                        'title' => 'UIS',
                        'frontendPackage' => '@finik/feature-uis',
                        'frontendPath' => 'packages/feature-uis',
                        'routePrefixes' => ['uis'],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        );
        mkdir($this->root . '/frontend/packages/feature-uis', 0775, true);
        file_put_contents(
            $this->root . '/frontend/packages/feature-uis/package.json',
            json_encode(['name' => '@finik/feature-uis'], JSON_THROW_ON_ERROR),
        );
        $this->writeJson('composer.json', ['require' => [], 'repositories' => []]);
        $this->writeJson('frontend/package.json', ['dependencies' => []]);
        file_put_contents($this->root . '/composer.lock', "{}\n");
        file_put_contents($this->root . '/frontend/bun.lock', "{}\n");
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testDiscoversOnlyRequiredPackages(): void
    {
        $loader = new ModuleManifestLoader($this->root);

        self::assertCount(1, $loader->discoverAll());
        self::assertCount(0, $loader->discover());

        $composer = $this->readJson('composer.json');
        $composer['require']['finik/module-uis'] = '^0.1';
        $this->writeJson('composer.json', $composer);

        self::assertCount(1, $loader->discover());
    }

    public function testInstallAndRemoveUpdateManifestsAndArtifacts(): void
    {
        $runner = new RecordingRunner();
        $manager = $this->manager($runner);

        $result = $manager->install('uis', new ModulePackageOperationOptions());
        self::assertSame('install', $result['operation']);

        $composer = $this->readJson('composer.json');
        self::assertSame('^0.1', $composer['require']['finik/module-uis'] ?? null);
        self::assertSame('modules/backend/uis', $composer['repositories']['finik-module-uis']['url'] ?? null);

        $frontend = $this->readJson('frontend/package.json');
        self::assertSame('workspace:*', $frontend['dependencies']['@finik/feature-uis'] ?? null);

        $generated = (string) file_get_contents($this->root . '/config/modules/generated.php');
        self::assertStringContainsString("'uis'", $generated);
        self::assertContains(
            ['composer', 'update', 'finik/module-uis', '--with-dependencies', '--no-interaction'],
            $runner->commands,
        );
        self::assertContains(['bun', 'install'], $runner->commands);

        $manager->remove('uis', new ModulePackageOperationOptions());

        $composer = $this->readJson('composer.json');
        self::assertArrayNotHasKey('finik/module-uis', $composer['require']);
        self::assertArrayNotHasKey('finik-module-uis', $composer['repositories']);
        $frontend = $this->readJson('frontend/package.json');
        self::assertArrayNotHasKey('@finik/feature-uis', $frontend['dependencies']);
        self::assertFalse(is_dir($this->root . '/modules/backend/uis'));
        self::assertFalse(is_dir($this->root . '/frontend/packages/feature-uis'));

        $generated = (string) file_get_contents($this->root . '/config/modules/generated.php');
        self::assertStringNotContainsString("'uis'", $generated);
    }

    public function testRemoveCanKeepSources(): void
    {
        $manager = $this->manager(new RecordingRunner());
        $manager->install('uis', new ModulePackageOperationOptions());
        $manager->remove('uis', new ModulePackageOperationOptions(keepSources: true));

        self::assertTrue(is_dir($this->root . '/modules/backend/uis'));
        self::assertTrue(is_dir($this->root . '/frontend/packages/feature-uis'));
    }

    public function testDryRunDoesNotChangeFiles(): void
    {
        $beforeComposer = (string) file_get_contents($this->root . '/composer.json');
        $beforeFrontend = (string) file_get_contents($this->root . '/frontend/package.json');

        $result = $this->manager(new RecordingRunner())->install(
            'uis',
            new ModulePackageOperationOptions(dryRun: true),
        );

        self::assertSame('install', $result['operation']);
        self::assertSame($beforeComposer, (string) file_get_contents($this->root . '/composer.json'));
        self::assertSame($beforeFrontend, (string) file_get_contents($this->root . '/frontend/package.json'));
    }

    public function testDeployCanUsePrebuiltTagWithoutBuild(): void
    {
        $runner = new RecordingRunner();
        $manager = $this->manager($runner);

        $result = $manager->install('uis', new ModulePackageOperationOptions(
            deploy: true,
            tag: 'prebuilt',
            host: 'example.test',
            sshKey: '/tmp/key',
            remoteDir: '/srv/finik',
        ));

        self::assertSame('prebuilt', $result['tag']);
        self::assertFalse($result['built']);
        self::assertTrue($result['deployed']);

        $hasBuild = false;
        $hasSave = false;
        $hasSsh = false;
        foreach ($runner->commands as $command) {
            if (($command[0] ?? '') === 'docker' && ($command[1] ?? '') === 'build') {
                $hasBuild = true;
            }
            if (($command[0] ?? '') === 'docker' && ($command[1] ?? '') === 'save') {
                $hasSave = true;
                self::assertContains('finik-app:prebuilt', $command);
                self::assertContains('finik-frontend:prebuilt', $command);
            }
            if (($command[0] ?? '') === 'ssh') {
                $hasSsh = true;
                self::assertContains('root@example.test', $command);
            }
        }

        self::assertFalse($hasBuild);
        self::assertTrue($hasSave);
        self::assertTrue($hasSsh);
    }

    public function testInstallRestoresSourcesRemovedByDefaultRemove(): void
    {
        $this->initGitRepository();
        $runner = new GitAwareRunner();
        $manager = $this->manager($runner);

        $manager->remove('uis', new ModulePackageOperationOptions());
        self::assertFalse(is_dir($this->root . '/modules/backend/uis'));
        self::assertFalse(is_dir($this->root . '/frontend/packages/feature-uis'));

        $result = $manager->install('uis', new ModulePackageOperationOptions());
        self::assertSame('install', $result['operation']);
        self::assertTrue(is_file($this->root . '/modules/backend/uis/composer.json'));
        self::assertTrue(is_file($this->root . '/frontend/packages/feature-uis/package.json'));

        $composer = $this->readJson('composer.json');
        self::assertSame('^0.1', $composer['require']['finik/module-uis'] ?? null);
    }

    public function testRestoresManifestsWhenComposerFails(): void
    {
        $beforeComposer = (string) file_get_contents($this->root . '/composer.json');
        $runner = new RecordingRunner(failOn: 'composer');
        $manager = $this->manager($runner);

        try {
            $manager->install('uis', new ModulePackageOperationOptions());
            self::fail('Ожидалась ошибка composer');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('runner failure', $e->getMessage());
        }

        self::assertSame($beforeComposer, (string) file_get_contents($this->root . '/composer.json'));
    }

    private function manager(ModulePackageCommandRunnerInterface $runner): ModulePackageManager
    {
        /** @var array<string, array<string, mixed>> $coreModules */
        $coreModules = require $this->root . '/config/modules/core.php';

        return new ModulePackageManager(
            $this->root,
            new ModuleManifestLoader($this->root),
            new ModuleManifestGenerator($this->root, new ModuleManifestLoader($this->root), $coreModules),
            $runner,
            $coreModules,
        );
    }

    private function initGitRepository(): void
    {
        $git = new SymfonyProcessCommandRunner();
        $git->run(['git', 'init'], $this->root);
        $git->run(['git', 'config', 'user.email', 'tests@finik.local'], $this->root);
        $git->run(['git', 'config', 'user.name', 'Finik Tests'], $this->root);
        $git->run(['git', 'add', '.'], $this->root);
        $git->run(['git', 'commit', '-m', 'test fixture'], $this->root);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $relativePath): array
    {
        $decoded = json_decode((string) file_get_contents($this->root . '/' . $relativePath), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeJson(string $relativePath, array $data): void
    {
        $absolute = $this->root . '/' . $relativePath;
        if (!is_dir(dirname($absolute))) {
            mkdir(dirname($absolute), 0775, true);
        }
        file_put_contents(
            $absolute,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
        );
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $directory . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
                continue;
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
        rmdir($directory);
    }
}

final class RecordingRunner implements ModulePackageCommandRunnerInterface
{
    /** @var list<list<string>> */
    public array $commands = [];

    public function __construct(private readonly ?string $failOn = null)
    {
    }

    public function run(array $command, ?string $cwd = null): string
    {
        $this->commands[] = $command;

        if ($this->failOn !== null && in_array($this->failOn, $command, true)) {
            throw new RuntimeException('runner failure: ' . implode(' ', $command));
        }

        return '';
    }
}

final class GitAwareRunner implements ModulePackageCommandRunnerInterface
{
    /** @var list<list<string>> */
    public array $commands = [];

    public function __construct(
        private readonly RecordingRunner $other = new RecordingRunner(),
        private readonly SymfonyProcessCommandRunner $git = new SymfonyProcessCommandRunner(),
    ) {
    }

    public function run(array $command, ?string $cwd = null): string
    {
        $this->commands[] = $command;

        if (($command[0] ?? '') === 'git') {
            return $this->git->run($command, $cwd);
        }

        return $this->other->run($command, $cwd);
    }
}
