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

namespace App\Module\Uis\Infrastructure\Client;

use App\Module\Uis\Application\Service\UisClientInterface;
use App\Module\Uis\Application\Service\UisSettingsServiceInterface;
use App\Module\Uis\Domain\Exception\UisApiException;
use App\Module\Uis\Domain\Exception\UisNotConfiguredException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

use function bin2hex;
use function is_array;
use function json_decode;
use function json_encode;
use function random_bytes;
use function rtrim;
use function str_ends_with;
use function trim;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

final readonly class UisCallApiClient implements UisClientInterface
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private UisSettingsServiceInterface $settings,
    ) {
    }

    public function call(string $method, array $params = []): array
    {
        if (!$this->settings->isEnabled()) {
            throw UisNotConfiguredException::disabled();
        }

        $token = $this->settings->getToken() ?? throw UisNotConfiguredException::token();
        $endpoint = trim($this->settings->getApiEndpoint());
        if ($endpoint === '') {
            throw UisNotConfiguredException::endpoint();
        }

        $payload = [
            'jsonrpc' => '2.0',
            'id' => bin2hex(random_bytes(8)),
            'method' => $method,
            'params' => ['access_token' => $token] + $params,
        ];

        $encoded = json_encode(
            $payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        $request = $this->requestFactory
            ->createRequest('POST', $this->url($endpoint))
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json');
        $request->getBody()->write($encoded);

        $response = $this->send($request);

        return $this->decode($response);
    }

    public function checkConnection(): array
    {
        return $this->call('get.employees', []);
    }

    public function startEmployeeCall(string $employee, string $phone): array
    {
        return $this->call('start.employee_call', [
            'employee' => $employee,
            'phone' => $phone,
        ]);
    }

    private function url(string $endpoint): string
    {
        $base = rtrim($endpoint, '/');
        if (str_ends_with($base, '/call_api/v4')) {
            return $base . '/';
        }

        return $base . '/call_api/v4/';
    }

    private function send(\Psr\Http\Message\RequestInterface $request): ResponseInterface
    {
        $lastError = null;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            try {
                $response = $this->httpClient->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                $lastError = $exception->getMessage();
                if ($attempt < self::MAX_ATTEMPTS) {
                    usleep(250_000 * $attempt);
                    continue;
                }

                break;
            }

            $status = $response->getStatusCode();
            if ($status !== 429 && $status < 500) {
                return $response;
            }

            if ($attempt < self::MAX_ATTEMPTS) {
                usleep(250_000 * $attempt);
            }
        }

        if ($lastError !== null) {
            throw UisApiException::transport($lastError);
        }

        throw UisApiException::rateLimit();
    }

    private function decode(ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status === 401 || $status === 403) {
            throw UisApiException::authentication();
        }
        if ($status === 429) {
            throw UisApiException::rateLimit();
        }
        if ($status < 200 || $status >= 300) {
            throw UisApiException::forStatus($status, $body);
        }

        try {
            /** @var mixed $decoded */
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw UisApiException::malformedResponse();
        }

        if (!is_array($decoded)) {
            throw UisApiException::malformedResponse();
        }

        $error = $decoded['error'] ?? null;
        if (is_array($error)) {
            throw UisApiException::rpcError(
                isset($error['code']) && (is_int($error['code']) || is_string($error['code'])) ? $error['code'] : null,
                isset($error['message']) && is_string($error['message']) ? $error['message'] : null,
            );
        }

        $result = $decoded['result'] ?? null;
        if (is_array($result)) {
            return $result;
        }

        return ['result' => $result];
    }
}
