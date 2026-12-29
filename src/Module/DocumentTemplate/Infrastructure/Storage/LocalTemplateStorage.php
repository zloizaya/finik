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

namespace App\Module\DocumentTemplate\Infrastructure\Storage;

use App\Module\DocumentTemplate\Domain\Service\TemplateStorageInterface;
use RuntimeException;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_file;
use function ltrim;
use function mkdir;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strlen;
use function substr;
use function unlink;

use const LOCK_EX;

final readonly class LocalTemplateStorage implements TemplateStorageInterface
{
    public const BUILTIN_PREFIX = 'builtin://';

    public function __construct(
        private string $rootPath,
        private ?string $builtinRootPath = null,
    ) {}

    public function write(string $relativePath, string $contents): void
    {
        if (str_starts_with($relativePath, self::BUILTIN_PREFIX)) {
            throw new RuntimeException('Built-in templates are read-only.');
        }

        $path = $this->absolutePath($relativePath);
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException("Failed to create template storage directory {$directory}.");
        }

        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new RuntimeException("Failed to write template file {$path}.");
        }
    }

    public function read(string $relativePath): string
    {
        $path = $this->absolutePath($relativePath);

        if (!is_file($path)) {
            throw new RuntimeException("Template file {$relativePath} not found in storage.");
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Failed to read template file {$path}.");
        }

        return $contents;
    }

    public function delete(string $relativePath): void
    {
        if (str_starts_with($relativePath, self::BUILTIN_PREFIX)) {
            // Встроенные ресурсы неизменяемы: удаление записи шаблона не трогает файл.
            return;
        }

        $path = $this->absolutePath($relativePath);

        if (is_file($path)) {
            unlink($path);
        }
    }

    public function exists(string $relativePath): bool
    {
        if (str_starts_with($relativePath, self::BUILTIN_PREFIX)) {
            try {
                return is_file($this->builtinPath($relativePath));
            } catch (RuntimeException) {
                return false;
            }
        }

        return is_file($this->absolutePath($relativePath));
    }

    private function absolutePath(string $relativePath): string
    {
        if (str_starts_with($relativePath, self::BUILTIN_PREFIX)) {
            return $this->builtinPath($relativePath);
        }

        if ($relativePath === '' || str_contains($relativePath, '..')) {
            throw new RuntimeException('Invalid template storage path.');
        }

        return $this->rootPath . '/' . ltrim($relativePath, '/');
    }

    private function builtinPath(string $relativePath): string
    {
        $name = substr($relativePath, strlen(self::BUILTIN_PREFIX));

        if ($name === '' || preg_match('/^[A-Za-z0-9._-]+$/', $name) !== 1 || str_contains($name, '..')) {
            throw new RuntimeException('Invalid built-in template path.');
        }

        $root = $this->builtinRootPath ?? dirname(__DIR__, 2) . '/Resources/defaults';

        return $root . '/' . $name;
    }
}