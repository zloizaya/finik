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

namespace App\Module\Imbox\Infrastructure\Storage;

use App\Module\Imbox\Domain\Service\ImboxAttachmentStorageInterface;
use RuntimeException;

use function bin2hex;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_file;
use function ltrim;
use function mkdir;
use function random_bytes;
use function rename;
use function str_contains;
use function unlink;

use const LOCK_EX;

final readonly class LocalImboxAttachmentStorage implements ImboxAttachmentStorageInterface
{
    public function __construct(private string $rootPath)
    {
    }

    public function write(string $relativePath, string $contents): void
    {
        $path = $this->absolutePath($relativePath);
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException('Failed to create attachment storage directory.');
        }

        $temporaryPath = $path . '.tmp.' . bin2hex(random_bytes(6));
        if (file_put_contents($temporaryPath, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Failed to write attachment file.');
        }

        if (!rename($temporaryPath, $path)) {
            @unlink($temporaryPath);

            throw new RuntimeException('Failed to finalize attachment file.');
        }
    }

    public function read(string $relativePath): string
    {
        $path = $this->absolutePath($relativePath);
        if (!is_file($path)) {
            throw new RuntimeException('Attachment file not found.');
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Failed to read attachment file.');
        }

        return $contents;
    }

    public function delete(string $relativePath): void
    {
        $path = $this->absolutePath($relativePath);
        if (is_file($path)) {
            unlink($path);
        }
    }

    public function exists(string $relativePath): bool
    {
        return is_file($this->absolutePath($relativePath));
    }

    public function absolutePath(string $relativePath): string
    {
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            throw new RuntimeException('Invalid attachment storage path.');
        }

        return rtrim($this->rootPath, '/') . '/' . ltrim($relativePath, '/');
    }
}
