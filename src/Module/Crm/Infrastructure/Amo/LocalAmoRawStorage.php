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

namespace App\Module\Crm\Infrastructure\Amo;

use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use JsonException;
use RuntimeException;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function gzdecode;
use function gzencode;
use function is_dir;
use function is_file;
use function json_decode;
use function json_encode;
use function ltrim;
use function mkdir;
use function preg_replace;
use function str_contains;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const LOCK_EX;

/**
 * Сырые ответы amoCRM хранятся gzip-JSON: один файл на сущность.
 * Путь: `{account}/{entityType}/{amoId}.json.gz`.
 */
final readonly class LocalAmoRawStorage implements AmoRawStorageInterface
{
    public function __construct(private string $rootPath) {}

    public function write(string $accountId, string $entityType, string $amoId, array $payload): string
    {
        $relativePath = $this->safe($accountId) . '/' . $this->safe($entityType) . '/' . $this->safe($amoId) . '.json.gz';
        $path = $this->rootPath . '/' . $relativePath;
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException("Failed to create amoCRM raw directory {$directory}.");
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $encoded = gzencode($json, 6);
        if ($encoded === false) {
            throw new RuntimeException('Failed to compress amoCRM raw payload.');
        }

        if (file_put_contents($path, $encoded, LOCK_EX) === false) {
            throw new RuntimeException("Failed to write amoCRM raw file {$path}.");
        }

        return $relativePath;
    }

    public function read(string $relativePath): array
    {
        $path = $this->absolutePath($relativePath);
        if (!is_file($path)) {
            throw new RuntimeException("amoCRM raw file not found: {$relativePath}.");
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException("Failed to read amoCRM raw file {$relativePath}.");
        }

        try {
            $decoded = json_decode((string) gzdecode($contents), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Corrupted amoCRM raw payload: ' . $relativePath, 0, $exception);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('amoCRM raw payload must be a JSON object: ' . $relativePath);
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public function exists(string $relativePath): bool
    {
        return is_file($this->absolutePath($relativePath));
    }

    private function absolutePath(string $relativePath): string
    {
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            throw new RuntimeException('Invalid amoCRM raw storage path.');
        }

        return $this->rootPath . '/' . ltrim($relativePath, '/');
    }

    private function safe(string $value): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $value);

        return $safe === null || $safe === '' ? 'unknown' : $safe;
    }
}
