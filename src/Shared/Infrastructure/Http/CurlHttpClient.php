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

namespace App\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\Exception\HttpNetworkException;
use HttpSoft\Message\Response;
use HttpSoft\Message\Stream;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

use function curl_close;
use function curl_errno;
use function curl_error;
use function curl_exec;
use function curl_getinfo;
use function curl_init;
use function curl_setopt_array;
use function explode;
use function is_string;
use function str_contains;
use function strlen;
use function trim;

/**
 * Простой PSR-18 HTTP-клиент на cURL.
 *
 * Без rate limiting и ретраев — это делает AbstractBankProvider. Поддерживает
 * опциональный mTLS (клиентский сертификат, ключ, CA) для кассовых интеграций.
 */
final class CurlHttpClient implements ClientInterface
{
    public function __construct(
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly ?string $certPath = null,
        private readonly ?string $keyPath = null,
        private readonly ?string $caPath = null,
    ) {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $ch = curl_init((string) $request->getUri());
        if ($ch === false) {
            throw new HttpNetworkException($request, 'Unable to initialize cURL.', 0);
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => $request->getMethod(),
            CURLOPT_HTTPHEADER => $this->buildHeaders($request),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        if ($this->certPath !== null) {
            $options[CURLOPT_SSLCERT] = $this->certPath;
        }

        if ($this->keyPath !== null) {
            $options[CURLOPT_SSLKEY] = $this->keyPath;
        }

        if ($this->caPath !== null) {
            $options[CURLOPT_CAINFO] = $this->caPath;
        }

        $body = (string) $request->getBody();
        if ($body !== '') {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        $headers = [];
        $options[CURLOPT_HEADERFUNCTION] = static function (\CurlHandle $curl, string $line) use (&$headers): int {
            $length = strlen($line);
            $trimmed = trim($line);

            if ($trimmed === '' || str_contains($trimmed, ':') === false) {
                return $length;
            }

            $parts = explode(':', $trimmed, 2);
            if (count($parts) < 2) {
                return $length;
            }
            $headers[trim($parts[0])][] = trim($parts[1]);

            return $length;
        };

        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);

        if ($body === false) {
            $error = curl_error($ch) ?: 'Unknown cURL error';
            $errno = curl_errno($ch);
            curl_close($ch);

            throw new HttpNetworkException($request, $error, $errno);
        }

        if (!is_string($body)) {
            curl_close($ch);

            throw new HttpNetworkException($request, 'Unexpected cURL response.', 0);
        }

        $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $stream = new Stream();
        $stream->write($body);
        $stream->rewind();

        return new Response($statusCode, $headers, $stream);
    }

    /**
     * @return list<string>
     */
    private function buildHeaders(RequestInterface $request): array
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                $headers[] = $name . ': ' . $value;
            }
        }

        return $headers;
    }
}