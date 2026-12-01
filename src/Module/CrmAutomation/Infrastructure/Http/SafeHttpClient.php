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

namespace App\Module\CrmAutomation\Infrastructure\Http;

use App\Module\CrmAutomation\Domain\Service\CrmAutomationOutboundClientInterface;
use App\Module\CrmAutomation\Domain\Service\OutboundUrlValidatorInterface;
use RuntimeException;

use function basename;
use function curl_close;
use function curl_errno;
use function curl_error;
use function curl_exec;
use function curl_getinfo;
use function curl_init;
use function curl_setopt_array;
use function explode;
use function is_string;
use function parse_url;
use function preg_match;
use function strlen;
use function strtolower;
use function substr;
use function trim;

use const CURLINFO_RESPONSE_CODE;
use const CURLOPT_CONNECTTIMEOUT;
use const CURLOPT_CUSTOMREQUEST;
use const CURLOPT_FOLLOWLOCATION;
use const CURLOPT_HEADERFUNCTION;
use const CURLOPT_HTTPHEADER;
use const CURLOPT_POSTFIELDS;
use const CURLOPT_PROTOCOLS;
use const CURLOPT_PROXY;
use const CURLOPT_RESOLVE;
use const CURLOPT_RETURNTRANSFER;
use const CURLOPT_SSL_VERIFYHOST;
use const CURLOPT_SSL_VERIFYPEER;
use const CURLOPT_TIMEOUT;
use const CURLOPT_WRITEFUNCTION;
use const CURLPROTO_HTTPS;

/**
 * Безопасный HTTP-клиент автоматизации.
 *
 * - только HTTPS (проверка в OutboundUrlValidator);
 * - DNS резолвится и валидируется до запроса, затем IP закрепляется через
 *   CURLOPT_RESOLVE — повторный DNS-ответ не может подменить адрес;
 * - редиректы запрещены;
 * - таймаут 10 секунд;
 * - тело ответа усекается до 64 КБ.
 */
final readonly class SafeHttpClient implements CrmAutomationOutboundClientInterface
{
    private const MAX_RESPONSE_BYTES = 65536;
    private const MAX_DOWNLOAD_BYTES = 10 * 1024 * 1024;
    private const TIMEOUT_SECONDS = 10;

    public function __construct(
        private OutboundUrlValidatorInterface $urls,
    ) {}

    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
    ): array {
        $started = microtime(true);
        [$status, $responseBody, $responseHeaders] = $this->execute(
            $method,
            $url,
            $headers,
            $body,
            self::MAX_RESPONSE_BYTES,
        );

        return [
            'status' => $status,
            'body' => $responseBody,
            'headers' => $responseHeaders,
            'durationMs' => (int) round((microtime(true) - $started) * 1000),
        ];
    }

    public function download(string $url): array
    {
        [$status, $contents, $headers] = $this->execute('GET', $url, [], null, self::MAX_DOWNLOAD_BYTES);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException(sprintf('File download failed with status %d.', $status));
        }

        $mimeType = 'application/octet-stream';
        foreach ($headers['content-type'] ?? [] as $value) {
            $candidate = strtolower(trim(explode(';', $value)[0]));
            if ($candidate !== '') {
                $mimeType = $candidate;

                break;
            }
        }

        $path = parse_url($url, PHP_URL_PATH);
        $fileName = is_string($path) ? basename($path) : 'download';
        if ($fileName === '' || $fileName === '.' || $fileName === '/') {
            $fileName = 'download';
        }

        return [
            'contents' => $contents,
            'mimeType' => $mimeType,
            'fileName' => $fileName,
        ];
    }

    /**
     * @param array<string, string> $headers
     * @return array{0: int, 1: string, 2: array<string, list<string>>}
     */
    private function execute(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        int $maxBytes,
    ): array {
        // Проверка и резолв выполняются заново перед каждым запросом.
        $ips = $this->urls->resolveAndAssert($url);
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['host'])) {
            throw new RuntimeException('Invalid URL.');
        }

        $host = $parts['host'];
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }
        $port = $parts['port'] ?? 443;
        $resolve = [];
        foreach ($ips as $ip) {
            $resolvedAddress = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;
            $resolve[] = sprintf('%s:%d:%s', $host, $port, $resolvedAddress);
        }

        $responseHeaders = [];
        $responseBody = '';

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Unable to initialize cURL.');
        }

        $curlHeaders = [];
        foreach ($headers as $name => $value) {
            $curlHeaders[] = $name . ': ' . $value;
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => $resolve,
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $curl, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $trimmed = trim($line);
                if ($trimmed === '' || str_contains($trimmed, ':') === false) {
                    return $length;
                }
                $pieces = explode(':', $trimmed, 2);
                if (count($pieces) !== 2) {
                    return $length;
                }
                $responseHeaders[strtolower(trim($pieces[0]))][] = trim($pieces[1]);

                return $length;
            },
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $curl, string $chunk) use (&$responseBody, $maxBytes): int {
                $length = strlen($chunk);
                $remaining = $maxBytes - strlen($responseBody);
                if ($remaining > 0) {
                    $responseBody .= substr($chunk, 0, $remaining);
                }

                return $length;
            },
        ];

        if ($body !== null && $body !== '' && strtoupper($method) !== 'GET' && strtoupper($method) !== 'HEAD') {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $options);
        $executed = curl_exec($ch);
        if ($executed === false) {
            $error = curl_error($ch) ?: 'Unknown cURL error';
            $errno = curl_errno($ch);
            curl_close($ch);

            throw new RuntimeException(sprintf('HTTP request failed: %s', $error), $errno);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, $responseBody, $responseHeaders];
    }
}
