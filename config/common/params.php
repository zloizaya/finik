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

use Cycle\Database\Config\Postgres\DsnConnectionConfig;
use Cycle\Database\Config\PostgresDriverConfig;
use Cycle\Schema\Generator;
use Yiisoft\Yii\Cycle\Schema\Provider\FromConveyorSchemaProvider;

$projectRoot = dirname(__DIR__, 2);

$moduleApiPaths = static function (string $moduleRoot): array {
    if (!is_dir($moduleRoot)) {
        return [];
    }

    $paths = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($moduleRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    foreach ($iterator as $file) {
        if ($file->isDir() && $file->getFilename() === 'Api') {
            $paths[] = $file->getPathname();
        }
    }

    sort($paths);

    return $paths;
};

return [
    'crm' => [
        'deals' => [
            'enabled' => true,
        ],
        'accounting' => [
            'enabled' => false,
        ],
        'auto_close' => [
            'enabled' => false,
        ],
    ],
    'currency' => [
        'multi_scale_enabled' => false,
    ],
    'onec' => [
        'deals' => [
            'enabled' => false,
        ],
    ],

    'modules' => require __DIR__ . '/modules.php',

    'application' => require __DIR__ . '/application.php',

    'yiisoft/aliases' => [
        'aliases' => require __DIR__ . '/aliases.php',
    ],

    'yiisoft/yii-cycle' => [
        'dbal' => [
            'query-logger' => null,
            'default' => 'default',
            'aliases' => [],
            'databases' => [
                'default' => ['connection' => 'postgres'],
            ],
            'connections' => [
                'postgres' => new PostgresDriverConfig(
                    connection: new DsnConnectionConfig(
                        dsn: sprintf(
                            'pgsql:host=%s;port=%s;dbname=%s',
                            (string) (getenv('DB_HOST') ?: 'db'),
                            (string) (getenv('DB_PORT') ?: '5432'),
                            (string) (getenv('POSTGRES_DB') ?: 'finance'),
                        ),
                        user: (string) (getenv('POSTGRES_USER') ?: 'finance'),
                        password: (string) (getenv('POSTGRES_PASSWORD') ?: 'finance'),
                    ),
                ),
            ],
        ],

        'migrations' => [
            'directory' => '@root/migrations',
            // Модульные миграции лежат в src/Module/<Module>/Migration.
            // Cycle обходит vendorDirectories рекурсивно; порядок задаётся
            // timestamp в именах файлов. Абсолютные пути обязательны:
            // MigrationConfigFactory резолвит alias только для directory.
            // Каталоги build-time пакетов добавляет migrations.generated.php.
            'vendorDirectories' => (static function () use ($projectRoot): array {
                $directories = array_values(array_filter(
                    glob($projectRoot . '/src/Module/*/Migration', GLOB_ONLYDIR) ?: [],
                ));

                $generatedFile = $projectRoot . '/config/migrations.generated.php';
                $generated = is_file($generatedFile) ? require $generatedFile : [];
                foreach (is_array($generated) ? $generated : [] as $relativeDirectory) {
                    if (!is_string($relativeDirectory) || $relativeDirectory === '') {
                        continue;
                    }
                    $absolute = $projectRoot . '/' . ltrim($relativeDirectory, '/');
                    if (is_dir($absolute)) {
                        $directories[] = $absolute;
                    }
                }

                return array_values(array_unique($directories));
            })(),
            'namespace' => 'App\\Migration',
            'table' => 'migration',
            'safe' => false,
        ],

        'schema-providers' => [
            FromConveyorSchemaProvider::class => FromConveyorSchemaProvider::config(
                generators: [
                    Generator\RenderTables::class,
                    Generator\RenderRelations::class,
                    Generator\RenderModifiers::class,
                    Generator\ForeignKeys::class,
                ],
            ),
        ],

        'entity-paths' => [
            '@src/Module',
            '@src/Shared/CustomField',
            // Build-time пакеты: Cycle находит их сущности в src/.
            ...(is_dir($projectRoot . '/modules/backend') ? ['@root/modules/backend'] : []),
        ],
    ],

    'yiisoft/yii-swagger' => [
        'annotation-paths' => [
            '@src/Api',
            ...$moduleApiPaths($projectRoot . '/src/Module'),
            ...$moduleApiPaths($projectRoot . '/modules/backend'),
        ],
        'ui-params' => [
            'persistAuthorization' => true,
        ],
        'open-api-options' => [],
    ],
];