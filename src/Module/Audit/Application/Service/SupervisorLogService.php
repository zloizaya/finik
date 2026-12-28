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
 */

namespace App\Module\Audit\Application\Service;

use App\Module\Audit\Domain\Exception\SupervisorLogException;
use App\Module\Audit\Domain\Service\SupervisorLogServiceInterface;
use Throwable;

use function basename;
use function count;
use function explode;
use function file_exists;
use function filesize;
use function fread;
use function fseek;
use function is_array;
use function is_readable;
use function is_string;
use function max;
use function min;
use function preg_match;
use function rtrim;
use function strlen;
use function substr;
use function trim;

final readonly class SupervisorLogService implements SupervisorLogServiceInterface
{
    private const int MAX_LENGTH = 262144;
    private const int MAX_TAIL_READ_BYTES = 2097152;

    public function __construct(
        private SupervisorConfig $config,
        private SupervisorRpcClientInterface $rpc,
    ) {
    }

    public function processes(): array
    {
        try {
            $raw = $this->rpc->call('supervisor.getAllProcessInfo');
        } catch (SupervisorLogException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw SupervisorLogException::unavailable($exception->getMessage());
        }

        if (!is_array($raw)) {
            throw SupervisorLogException::unavailable('Supervisor RPC вернул некорректный список процессов.');
        }

        $result = [];
        foreach ($raw as $item) {
            if (!is_array($item) || !isset($item['name']) || !is_string($item['name'])) {
                continue;
            }
            $result[] = [
                'name' => $item['name'],
                'state' => is_string($item['statename'] ?? null) ? $item['statename'] : (string) ($item['state'] ?? ''),
                'pid' => (int) ($item['pid'] ?? 0),
                'uptime' => isset($item['start']) && is_numeric($item['start'])
                    ? max(0, time() - (int) $item['start'])
                    : null,
                'stdoutLogfile' => is_string($item['stdout_logfile'] ?? null) ? $item['stdout_logfile'] : null,
                'stderrLogfile' => is_string($item['stderr_logfile'] ?? null) ? $item['stderr_logfile'] : null,
            ];
        }

        usort($result, static fn (array $a, array $b): int => strcmp((string) $a['name'], (string) $b['name']));

        return $result;
    }

    public function activityLog(int $offset = 0, int $length = 65536, ?int $tail = null): array
    {
        $offset = max(0, $offset);
        $length = min(max(1, $length), self::MAX_LENGTH);

        if ($tail !== null) {
            $tail = max(1, $tail);
            try {
                $raw = $this->readRpcLogTail('supervisor.readLog', [], $tail);
                $normalized = $this->normalizeTail($raw['content'], $tail, $raw['clipped']);
                $content = $normalized['content'];
                $start = max(0, strlen($raw['content']) - strlen($content));
                $total = $raw['totalSize'] > 0 ? $raw['totalSize'] : strlen($raw['content']);

                return [
                    'content' => $content,
                    'offset' => $start,
                    'length' => strlen($content),
                    'totalSize' => max($total, $start + strlen($content)),
                    'truncated' => $normalized['truncated'] || $raw['truncated'],
                    'source' => 'rpc',
                ];
            } catch (SupervisorLogException) {
                $file = $this->readFileTail($this->config->activityLog, $tail);
                if ($file === null) {
                    throw SupervisorLogException::unavailable('RPC и файл лога Supervisor недоступны.');
                }

                return $file;
            }
        }

        try {
            $content = $this->rpc->call('supervisor.readLog', [$offset, $length]);
            $content = is_string($content) ? $content : '';
            $hasMore = strlen($content) >= $length;
            $total = $offset + strlen($content) + ($hasMore ? 1 : 0);

            return [
                'content' => $content,
                'offset' => $offset,
                'length' => strlen($content),
                'totalSize' => $total,
                'truncated' => $hasMore,
                'source' => 'rpc',
            ];
        } catch (SupervisorLogException) {
            $file = $this->readFileSlice($this->config->activityLog, $offset, $length);
            if ($file === null) {
                throw SupervisorLogException::unavailable('RPC и файл лога Supervisor недоступны.');
            }

            return [
                'content' => $file['content'],
                'offset' => $offset,
                'length' => strlen($file['content']),
                'totalSize' => $file['totalSize'],
                'truncated' => $offset + $length < $file['totalSize'],
                'source' => 'file',
            ];
        }
    }

    public function processLog(
        string $name,
        string $stream,
        int $offset = 0,
        int $length = 65536,
        ?int $tail = null,
    ): array {
        $name = trim($name);
        if ($name === '' || preg_match('/^[A-Za-z0-9_.:-]+$/', $name) !== 1) {
            throw SupervisorLogException::processNotFound($name);
        }
        if ($stream !== 'stdout' && $stream !== 'stderr') {
            throw SupervisorLogException::invalidStream($stream);
        }

        $process = $this->findProcess($name);
        if ($process === null) {
            throw SupervisorLogException::processNotFound($name);
        }

        $offset = max(0, $offset);
        $length = min(max(1, $length), self::MAX_LENGTH);
        $method = $stream === 'stdout' ? 'supervisor.readProcessStdoutLog' : 'supervisor.readProcessStderrLog';
        $tailMethod = $stream === 'stdout' ? 'supervisor.tailProcessStdoutLog' : 'supervisor.tailProcessStderrLog';

        if ($tail !== null) {
            $tail = max(1, $tail);
            try {
                $raw = $this->readRpcLogTail($method, [$name], $tail, true);
            } catch (SupervisorLogException) {
                $path = $this->resolveProcessLogPath($process, $stream);
                $file = $path === null ? null : $this->readFileTail($path, $tail);
                if ($file === null) {
                    throw SupervisorLogException::unavailable('Лог процесса недоступен.');
                }

                return $file;
            }

            $normalized = $this->normalizeTail($raw['content'], $tail, $raw['clipped']);
            $content = $normalized['content'];
            $start = max(0, strlen($raw['content']) - strlen($content));
            $total = $raw['totalSize'] > 0 ? $raw['totalSize'] : strlen($raw['content']);

            return [
                'content' => $content,
                'offset' => $start,
                'length' => strlen($content),
                'totalSize' => max($total, $start + strlen($content)),
                'truncated' => $normalized['truncated'] || $raw['truncated'],
                'source' => 'rpc',
            ];
        }

        try {
            $content = $this->rpc->call($method, [$name, $offset, $length]);
            $content = is_string($content) ? $content : '';
            $hasMore = strlen($content) >= $length;

            return [
                'content' => $content,
                'offset' => $offset,
                'length' => strlen($content),
                'totalSize' => $offset + strlen($content) + ($hasMore ? 1 : 0),
                'truncated' => $hasMore,
                'source' => 'rpc',
            ];
        } catch (SupervisorLogException) {
            $path = $this->resolveProcessLogPath($process, $stream);
            $file = $path === null ? null : $this->readFileSlice($path, $offset, $length);
            if ($file === null) {
                throw SupervisorLogException::unavailable('RPC и файл лога процесса недоступны.');
            }

            return [
                'content' => $file['content'],
                'offset' => $offset,
                'length' => strlen($file['content']),
                'totalSize' => $file['totalSize'],
                'truncated' => $offset + $length < $file['totalSize'],
                'source' => 'file',
            ];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findProcess(string $name): ?array
    {
        try {
            $raw = $this->rpc->call('supervisor.getAllProcessInfo');
        } catch (Throwable) {
            return null;
        }
        if (!is_array($raw)) {
            return null;
        }
        foreach ($raw as $item) {
            if (is_array($item) && ($item['name'] ?? null) === $name) {
                /** @var array<string, mixed> $item */
                return $item;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $process
     */
    private function resolveProcessLogPath(array $process, string $stream): ?string
    {
        $key = $stream === 'stdout' ? 'stdout_logfile' : 'stderr_logfile';
        $configured = $process[$key] ?? null;
        if (is_string($configured) && $configured !== '' && is_readable($configured)) {
            return $configured;
        }

        if (is_string($configured) && $configured !== '') {
            $candidate = rtrim($this->config->childLogDir, '/') . '/' . basename($configured);
            if (is_readable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param list<mixed> $params
     * @return array{content: string, clipped: bool, truncated: bool, totalSize: int}
     */
    private function readRpcLogTail(string $method, array $params, int $tail, bool $isProcess = false): array
    {
        $maxBytes = min(self::MAX_TAIL_READ_BYTES, max(4096, $tail * 1024));
        $content = '';
        $clipped = false;
        $total = 0;

        if ($isProcess) {
            $tailMethod = $method === 'supervisor.readProcessStdoutLog' ? 'supervisor.tailProcessStdoutLog' : 'supervisor.tailProcessStderrLog';
            try {
                $info = $this->rpc->call($tailMethod, [$params[0], 0, 0]);
                if (is_array($info) && isset($info[1])) {
                    $total = (int) $info[1];
                }
            } catch (Throwable) {
                // Fall through to negative-offset read.
            }
            try {
                $bytes = $this->rpc->call($method, [$params[0], -$maxBytes, 0]);
                $content = is_string($bytes) ? $bytes : '';
                $clipped = strlen($content) >= $maxBytes || $total > strlen($content);
            } catch (SupervisorLogException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                throw SupervisorLogException::unavailable($exception->getMessage());
            }
        } else {
            try {
                $bytes = $this->rpc->call($method, [-$maxBytes, 0]);
                $content = is_string($bytes) ? $bytes : '';
                $clipped = strlen($content) >= $maxBytes;
                $total = strlen($content);
            } catch (SupervisorLogException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                throw SupervisorLogException::unavailable($exception->getMessage());
            }
        }

        return [
            'content' => $content,
            'clipped' => $clipped,
            'truncated' => $clipped,
            'totalSize' => $total,
        ];
    }

    /**
     * @return array{content: string, truncated: bool}
     */
    private function normalizeTail(string $raw, int $tail, bool $clipped): array
    {
        $lines = explode("\n", rtrim($raw, "\r\n"));
        $count = count($lines);
        $truncated = $clipped;
        if ($count > $tail) {
            $lines = array_slice($lines, -$tail);
            $truncated = true;
        }

        return ['content' => implode("\n", $lines), 'truncated' => $truncated];
    }

    /**
     * @return array{content: string, totalSize: int}|null
     */
    private function readFileSlice(string $path, int $offset, int $length): ?array
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $size = filesize($path);
        if ($size === false) {
            return null;
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        try {
            fseek($handle, $offset);
            $content = fread($handle, $length);
            $content = $content === false ? '' : $content;
        } finally {
            fclose($handle);
        }

        return ['content' => $content, 'totalSize' => $size];
    }

    /**
     * @return array{content: string, offset: int, length: int, totalSize: int, truncated: bool, source: string}|null
     */
    private function readFileTail(string $path, int $tail): ?array
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $size = filesize($path);
        if ($size === false) {
            return null;
        }
        $maxBytes = min(self::MAX_TAIL_READ_BYTES, max(4096, $tail * 1024));
        $start = max(0, $size - $maxBytes);
        $slice = $this->readFileSlice($path, $start, $size - $start);
        if ($slice === null) {
            return null;
        }
        $normalized = $this->normalizeTail($slice['content'], $tail, $start > 0);
        $content = $normalized['content'];
        $contentStart = max($start, $size - strlen($content));

        return [
            'content' => $content,
            'offset' => $contentStart,
            'length' => strlen($content),
            'totalSize' => $size,
            'truncated' => $normalized['truncated'],
            'source' => 'file',
        ];
    }
}
