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
use Codeception\Test\Unit;
use RuntimeException;

use function dirname;
use function file_put_contents;
use function is_dir;
use function is_link;
use function mkdir;
use function rmdir;
use function scandir;
use function symlink;
use function sys_get_temp_dir;
use function unlink;

final class ModuleManifestGeneratorTest extends Unit
{
    private string $root;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/finik-modules-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/config/modules', 0775, true);
        file_put_contents($this->root . '/config/modules/core.php', "<?php\nreturn ['auth' => ['routePrefixes' => ['auth']]];\n");
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testGeneratesManifestArtifacts(): void
    {
        $package = $this->root . '/modules/backend/uis';
        mkdir($package . '/migrations', 0775, true);
        file_put_contents($package . '/composer.json', json_encode([
            'name' => 'finik/uis',
            'version' => '1.2.3',
            'extra' => [
                'finik-module' => [
                    'key' => 'uis',
                    'title' => 'UIS',
                    'description' => 'Calls',
                    'group' => 'Интеграции',
                    'backendModule' => 'Uis',
                    'frontendPackage' => '@finik/feature-uis',
                    'frontendFeatures' => ['uis'],
                    'routePrefixes' => ['uis'],
                    'slots' => ['deal-detail'],
                    'commands' => ['uis:sync' => 'App\\Module\\Uis\\Console\\SyncCommand'],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        // Path-репозиторий Composer создаёт vendor/finik/uis симлинком на
        // modules/backend/uis. Тот же composer.json не должен считаться дважды.
        mkdir($this->root . '/vendor/finik', 0775, true);
        symlink($package, $this->root . '/vendor/finik/uis');

        $generator = $this->generator();
        $files = $generator->generate();

        self::assertStringContainsString("'uis'", $files['config/modules/generated.php']);
        self::assertStringContainsString('modules/backend/uis/migrations', $files['config/migrations.generated.php']);
        self::assertStringContainsString('uis:sync', $files['config/console/commands.generated.php']);
        self::assertStringContainsString('@finik/feature-uis', $files['frontend/src/finik/modules.generated.ts']);
        self::assertStringContainsString('@finik/feature-uis', $files['frontend/transpile-packages.generated.json']);
        self::assertStringContainsString(
            'export const MODULE_EXPORTS = {};',
            $files['frontend/src/finik/app/module-exports.generated.ts'],
        );
        self::assertStringContainsString('1.2.3', $files['modules.lock.json']);

        foreach ($files as $path => $content) {
            $absolute = $this->root . '/' . $path;
            if (!is_dir(dirname($absolute))) {
                mkdir(dirname($absolute), 0775, true);
            }
            file_put_contents($absolute, $content);
        }

        self::assertSame([], $generator->check());
    }

    public function testGeneratesFrontendModuleExportsOnlyForPackagesWithFrontendPath(): void
    {
        mkdir($this->root . '/frontend/packages/feature-uis', 0775, true);
        file_put_contents($this->root . '/frontend/packages/feature-uis/package.json', '{}');

        $uis = $this->root . '/modules/backend/uis';
        mkdir($uis, 0775, true);
        file_put_contents($uis . '/composer.json', json_encode([
            'name' => 'finik/uis',
            'version' => '0.1.0',
            'extra' => [
                'finik-module' => [
                    'key' => 'uis',
                    'frontendPackage' => '@finik/feature-uis',
                    'frontendPath' => 'packages/feature-uis',
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $crm = $this->root . '/modules/backend/crm';
        mkdir($crm, 0775, true);
        file_put_contents($crm . '/composer.json', json_encode([
            'name' => 'finik/crm',
            'version' => '0.1.0',
            'extra' => [
                'finik-module' => [
                    'key' => 'crm',
                    'frontendPackage' => '@finik/feature-crm',
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $files = $this->generator()->generate();
        $registry = $files['frontend/src/finik/app/module-exports.generated.ts'];

        self::assertStringContainsString(
            'import * as module_uis from "@finik/feature-uis";',
            $registry,
        );
        self::assertStringContainsString('"uis": module_uis', $registry);
        self::assertStringNotContainsString('feature-crm', $registry);
        self::assertStringContainsString(
            '"frontendPath": "packages/feature-uis"',
            $files['frontend/src/finik/modules.generated.ts'],
        );
    }

    public function testCoreModulesContributeFrontendExportsWithoutPackageManifests(): void
    {
        file_put_contents(
            $this->root . '/config/modules/core.php',
            "<?php\nreturn [\n"
            . "    'crm-automation' => [\n"
            . "        'routePrefixes' => ['crm-automation'],\n"
            . "        'frontendPackage' => '@finik/feature-crm-automation',\n"
            . "        'frontendPath' => 'packages/feature-crm-automation',\n"
            . "    ],\n"
            . "    'imbox' => [\n"
            . "        'routePrefixes' => ['imbox'],\n"
            . "        'frontendPackage' => '@finik/feature-imbox',\n"
            . "        'frontendPath' => 'packages/feature-imbox',\n"
            . "    ],\n"
            . "    'missing' => [\n"
            . "        'frontendPackage' => '@finik/feature-missing',\n"
            . "        'frontendPath' => 'packages/feature-missing',\n"
            . "    ],\n"
            . "];\n",
        );

        mkdir($this->root . '/frontend/packages/feature-imbox', 0775, true);
        file_put_contents($this->root . '/frontend/packages/feature-imbox/package.json', '{}');

        $files = $this->generator()->generate();
        $registry = $files['frontend/src/finik/app/module-exports.generated.ts'];

        self::assertStringContainsString('import * as module_imbox from "@finik/feature-imbox";', $registry);
        self::assertStringContainsString('"imbox": module_imbox', $registry);
        self::assertStringNotContainsString('feature-crm-automation', $registry);
        self::assertStringNotContainsString('feature-missing', $registry);
        self::assertStringNotContainsString('"key": "imbox"', $files['frontend/src/finik/modules.generated.ts']);
        self::assertStringNotContainsString('"imbox"', $files['modules.lock.json']);
    }

    public function testRejectsCoreFrontendPathWithoutFrontendPackage(): void
    {
        file_put_contents(
            $this->root . '/config/modules/core.php',
            "<?php\nreturn [\n"
            . "    'imbox' => [\n"
            . "        'frontendPath' => 'packages/feature-imbox',\n"
            . "    ],\n"
            . "];\n",
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('config/modules/core.php');
        $this->generator()->generate();
    }

    public function testRejectsFrontendPathWithoutFrontendPackage(): void
    {
        $package = $this->root . '/modules/backend/uis';
        mkdir($package, 0775, true);
        file_put_contents($package . '/composer.json', json_encode([
            'name' => 'finik/uis',
            'extra' => [
                'finik-module' => [
                    'key' => 'uis',
                    'frontendPath' => 'packages/feature-uis',
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('без frontendPackage');
        $this->generator()->generate();
    }

    public function testRejectsManifestKeyCollidingWithCoreModule(): void
    {
        $package = $this->root . '/modules/backend/auth';
        mkdir($package, 0775, true);
        file_put_contents($package . '/composer.json', json_encode([
            'name' => 'finik/auth-package',
            'extra' => ['finik-module' => ['key' => 'auth', 'title' => 'Auth']],
        ], JSON_THROW_ON_ERROR));

        $generator = $this->generator();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('уже объявлен');
        $generator->generate();
    }

    public function testRejectsCommandCollidingWithCoreCommand(): void
    {
        $package = $this->root . '/modules/backend/uis';
        mkdir($package, 0775, true);
        file_put_contents($package . '/composer.json', json_encode([
            'name' => 'finik/uis',
            'extra' => [
                'finik-module' => [
                    'key' => 'uis',
                    'commands' => ['uis:sync' => 'App\\Module\\Uis\\Console\\SyncCommand'],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $generator = $this->generator(['uis:sync' => 'App\\Module\\Core\\Console\\SyncCommand']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('уже занята');
        $generator->generate();
    }

    public function testStatusReportsPackagesAndArtifactFreshness(): void
    {
        $package = $this->root . '/modules/backend/uis';
        mkdir($package . '/migrations', 0775, true);
        file_put_contents($package . '/composer.json', json_encode([
            'name' => 'finik/uis',
            'version' => '1.2.3',
            'extra' => [
                'finik-module' => [
                    'key' => 'uis',
                    'title' => 'UIS',
                    'commands' => ['uis:sync' => 'App\\Module\\Uis\\Console\\SyncCommand'],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $generator = $this->generator();
        $status = $generator->status();

        self::assertFalse($status['current']);
        self::assertNotSame([], $status['artifacts']);
        self::assertCount(1, $status['packages']);
        self::assertSame('uis', $status['packages'][0]['key']);
        self::assertSame('finik/uis', $status['packages'][0]['package']);
        self::assertSame('1.2.3', $status['packages'][0]['version']);
        self::assertSame(1, $status['packages'][0]['commands']);

        foreach ($generator->generate() as $path => $content) {
            $absolute = $this->root . '/' . $path;
            if (!is_dir(dirname($absolute))) {
                mkdir(dirname($absolute), 0775, true);
            }
            file_put_contents($absolute, $content);
        }

        $status = $generator->status();
        self::assertTrue($status['current']);
        self::assertSame([], $status['artifacts']);
    }

    public function testDoctorValidatesComposerAndFrontendWiring(): void
    {
        $package = $this->root . '/modules/backend/uis';
        mkdir($package, 0775, true);
        file_put_contents($package . '/composer.json', json_encode([
            'name' => 'finik/uis',
            'version' => '0.1.0',
            'extra' => [
                'finik-module' => [
                    'key' => 'uis',
                    'frontendPackage' => '@finik/feature-uis',
                    'frontendPath' => 'packages/feature-uis',
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        mkdir($this->root . '/frontend/packages/feature-uis', 0775, true);
        file_put_contents(
            $this->root . '/frontend/packages/feature-uis/package.json',
            json_encode(['name' => '@finik/feature-uis'], JSON_THROW_ON_ERROR),
        );
        file_put_contents(
            $this->root . '/frontend/package.json',
            json_encode([
                'dependencies' => ['@finik/feature-uis' => 'workspace:*'],
            ], JSON_THROW_ON_ERROR),
        );
        file_put_contents(
            $this->root . '/composer.json',
            json_encode([
                'require' => ['finik/uis' => '^0.1'],
                'repositories' => [
                    'finik-module-uis' => [
                        'type' => 'path',
                        'url' => 'modules/backend/uis',
                        'options' => ['symlink' => true],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        );

        $generator = $this->generator();
        foreach ($generator->generate() as $path => $content) {
            $absolute = $this->root . '/' . $path;
            if (!is_dir(dirname($absolute))) {
                mkdir(dirname($absolute), 0775, true);
            }
            file_put_contents($absolute, $content);
        }

        $doctor = $generator->doctor();
        self::assertTrue($doctor['ok'], implode("\n", $doctor['errors']));
        self::assertSame(1, $doctor['packages']);
        self::assertSame([], $doctor['errors']);

        file_put_contents(
            $this->root . '/composer.json',
            json_encode([
                'require' => [],
                'repositories' => [
                    'finik-module-uis' => [
                        'type' => 'path',
                        'url' => 'modules/backend/uis',
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        );

        $doctor = $generator->doctor();
        self::assertFalse($doctor['ok']);
        self::assertStringContainsString('require', implode("\n", $doctor['errors']));
    }

    /**
     * @param array<string, class-string> $coreCommands
     */
    private function generator(array $coreCommands = []): ModuleManifestGenerator
    {
        /** @var array<string, array<string, mixed>> $coreModules */
        $coreModules = require $this->root . '/config/modules/core.php';

        return new ModuleManifestGenerator(
            $this->root,
            new ModuleManifestLoader($this->root),
            $coreModules,
            $coreCommands,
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
            if (is_link($path)) {
                unlink($path);
                continue;
            }
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
