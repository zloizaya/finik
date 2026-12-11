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

/**
 * Находит composer-пакеты с манифестом extra.finik-module.
 */
final readonly class ModuleManifestLoader
{
    public function __construct(private string $projectRoot)
    {
    }

    /**
     * @return list<ModuleManifest>
     */
    public function discover(): array
    {
        $composerFiles = [
            ...glob($this->projectRoot . '/modules/backend/*/composer.json') ?: [],
            ...glob($this->projectRoot . '/vendor/finik/*/composer.json') ?: [],
        ];
        sort($composerFiles);

        $manifests = [];
        $seen = [];
        $seenFiles = [];
        foreach ($composerFiles as $composerFile) {
            // Path-репозиторий Composer создаёт vendor/finik/<module> симлинком
            // на modules/backend/<module>, поэтому один composer.json находится
            // по двум путям. Считаем его один раз (сначала идёт локальный путь).
            $realPath = realpath($composerFile) ?: $composerFile;
            if (isset($seenFiles[$realPath])) {
                continue;
            }
            $seenFiles[$realPath] = true;

            $manifest = $this->read($composerFile);
            if ($manifest === null) {
                continue;
            }

            if (isset($seen[$manifest->key])) {
                throw new RuntimeException(sprintf(
                    'Модуль "%s" объявлен дважды: %s и %s',
                    $manifest->key,
                    $seen[$manifest->key],
                    $manifest->packagePath,
                ));
            }

            $seen[$manifest->key] = $manifest->packagePath;
            $manifests[] = $manifest;
        }

        usort($manifests, static fn (ModuleManifest $a, ModuleManifest $b): int => $a->key <=> $b->key);

        return $manifests;
    }

    private function read(string $composerFile): ?ModuleManifest
    {
        $json = file_get_contents($composerFile);
        if ($json === false) {
            throw new RuntimeException('Не удалось прочитать ' . $composerFile);
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Некорректный JSON в ' . $composerFile . ': ' . $e->getMessage(), 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('composer.json должен содержать JSON-объект: ' . $composerFile);
        }
        /** @var array<string, mixed> $composer */
        $composer = $decoded;

        $data = $composer['extra']['finik-module'] ?? null;
        if (!is_array($data)) {
            return null;
        }
        /** @var array<string, mixed> $data */

        $packagePath = str_replace('\\', '/', dirname($composerFile));
        $relativePath = ltrim(str_replace($this->projectRoot, '', $packagePath), '/');

        return ModuleManifest::fromArray($data, $composer, $relativePath);
    }
}
