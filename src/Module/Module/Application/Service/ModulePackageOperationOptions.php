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

/**
 * Параметры install/remove build-time пакета.
 */
final readonly class ModulePackageOperationOptions
{
    public function __construct(
        public bool $dryRun = false,
        public bool $build = false,
        public bool $deploy = false,
        public bool $keepSources = false,
        public string $tag = '',
        public string $host = '',
        public string $sshKey = '',
        public string $sshUser = 'root',
        public string $remoteDir = '',
        public string $compose = 'docker-compose.prod.yaml',
        public string $appImage = 'finik-app',
        public string $frontendImage = 'finik-frontend',
        public string $healthUrl = 'http://127.0.0.1:8080/health',
    ) {
    }
}
