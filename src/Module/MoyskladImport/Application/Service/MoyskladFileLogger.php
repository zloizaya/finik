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

namespace App\Module\MoyskladImport\Application\Service;

use DateTimeImmutable;
use JsonException;

use function dirname;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_scalar;
use function json_encode;
use function mkdir;
use function sprintf;

use const DATE_ATOM;
use const FILE_APPEND;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const LOCK_EX;

/**
 * Простой файловый логгер импорта МойСклад: пишет в runtime/logs/moysklad-import.log.
 */
final class MoyskladFileLogger
{
    private readonly string $logFile;

    public function __construct(?string $logFile = null)
    {
        $this->logFile = $logFile ?? dirname(__DIR__, 5) . '/runtime/logs/moysklad-import.log';
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    public function getLogFile(): string
    {
        return $this->logFile;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function write(string $level, string $message, array $context = []): void
    {
        $contextPart = '';
        if ($context !== []) {
            try {
                $contextPart = ' ' . json_encode(
                    $this->normalizeContext($context),
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                );
            } catch (JsonException) {
                $contextPart = '';
            }
        }

        $line = sprintf(
            "[%s] %s %s%s\n",
            (new DateTimeImmutable())->format(DATE_ATOM),
            $level,
            $message,
            $contextPart,
        );

        $dir = dirname($this->logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        @file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * @param array<array-key, mixed> $context
     * @return array<array-key, mixed>
     */
    private function normalizeContext(array $context): array
    {
        $normalized = [];
        foreach ($context as $key => $value) {
            if ($value === null || is_scalar($value)) {
                $normalized[$key] = $value;
                continue;
            }
            if (is_array($value)) {
                $normalized[$key] = $this->normalizeContext($value);
                continue;
            }
            $normalized[$key] = '[' . get_debug_type($value) . ']';
        }

        return $normalized;
    }
}
