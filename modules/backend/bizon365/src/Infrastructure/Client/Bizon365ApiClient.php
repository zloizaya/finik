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

namespace App\Module\Bizon365\Infrastructure\Client;

use App\Module\Bizon365\Domain\Exception\Bizon365ApiException;
use App\Module\Bizon365\Domain\Exception\Bizon365NotConfiguredException;
use App\Module\Bizon365\Domain\Service\Bizon365ClientInterface;
use App\Module\Bizon365\Domain\Service\Bizon365SettingsServiceInterface;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;

use function array_filter;
use function array_merge;
use function array_values;
use function http_build_query;
use function is_array;
use function is_int;
use function is_scalar;
use function json_decode;
use function json_encode;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function trim;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * HTTP-клиент Bizon365 API v2.
 *
 * Токен передаётся в заголовке X-Token и никогда не попадает в URL или логи.
 * Все ответы приводятся к массивам; пагинация остаётся на вызывающем сервисе.
 */
final readonly class Bizon365ApiClient implements Bizon365ClientInterface
{
    private const BASE_URL = 'https://online.bizon365.ru/api/v2/';
    private const MAX_ATTEMPTS = 3;
    private const DEFAULT_LIMIT = 100;

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private Bizon365SettingsServiceInterface $settings,
    ) {
    }

    public function getProjects(): array
    {
        $data = $this->request('GET', 'user/getProjects', needsProject: false);

        return $this->items($data, 'projects');
    }

    public function getReports(int $skip = 0, int $limit = 100, ?string $type = null): array
    {
        $query = [
            'skip' => (string) max(0, $skip),
            'limit' => (string) $this->limit($limit),
        ];
        if ($type !== null && trim($type) !== '') {
            $query['type'] = $type;
        }

        $data = $this->request('GET', 'reports/getlist', $query);

        return [
            'items' => $this->items($data, 'reports'),
            'total' => $this->total($data),
        ];
    }

    public function getReport(string $webinarId): array
    {
        $data = $this->request('GET', 'reports/get', ['webinarId' => $webinarId]);
        $report = $data['report'] ?? $data;
        if (!is_array($report)) {
            return [];
        }

        $result = [];
        foreach ($report as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    public function getSubscribers(string $pageId, int $skip = 0, int $limit = 100): array
    {
        $data = $this->request('GET', 'subpages/getSubscribers', [
            'pageId' => $pageId,
            'skip' => (string) max(0, $skip),
            'limit' => (string) $this->limit($limit),
        ]);

        return [
            'items' => $this->items($data, 'subscribers'),
            'total' => $this->total($data),
        ];
    }

    public function getOrders(int $skip = 0, int $limit = 100, array $filters = []): array
    {
        $query = array_merge($filters, [
            'skip' => (string) max(0, $skip),
            'limit' => (string) $this->limit($limit),
        ]);

        $data = $this->request('GET', 'orders/getorders', $query);

        return [
            'items' => $this->items($data, 'orders'),
            'total' => $this->total($data),
        ];
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function request(
        string $method,
        string $path,
        array $query = [],
        ?array $payload = null,
        bool $needsProject = true,
    ): array {
        $token = $this->settings->getToken();
        if ($token === null) {
            throw Bizon365NotConfiguredException::forToken();
        }

        $url = $this->url($path, $query, $needsProject);
        $request = $this->requestFactory
            ->createRequest($method, $url)
            ->withHeader('X-Token', $token)
            ->withHeader('Accept', 'application/json');

        if ($payload !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->stream(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)));
        }

        $response = $this->send($request);
        $body = (string) $response->getBody();

        return $this->decode($response->getStatusCode(), $body);
    }

    private function send(\Psr\Http\Message\RequestInterface $request): ResponseInterface
    {
        $lastException = null;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            try {
                $response = $this->httpClient->sendRequest($request);
                $status = $response->getStatusCode();
                if (($status === 429 || $status >= 500) && $attempt < self::MAX_ATTEMPTS) {
                    usleep(250_000 * $attempt);
                    continue;
                }

                return $response;
            } catch (ClientExceptionInterface $exception) {
                $lastException = $exception;
                if ($attempt < self::MAX_ATTEMPTS) {
                    usleep(250_000 * $attempt);
                }
            }
        }

        throw Bizon365ApiException::transport($lastException?->getMessage() ?? 'unknown error');
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(int $status, string $body): array
    {
        if ($status === 401 || $status === 403) {
            throw Bizon365ApiException::authentication();
        }
        if ($status === 429) {
            throw Bizon365ApiException::rateLimit();
        }
        if ($status < 200 || $status >= 300) {
            throw Bizon365ApiException::forStatus($status, $body);
        }
        if (trim($body) === '') {
            return [];
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw Bizon365ApiException::malformedResponse();
        }

        if (!is_array($decoded)) {
            throw Bizon365ApiException::malformedResponse();
        }

        if (($decoded['result'] ?? null) === false || ($decoded['status'] ?? null) === 'error') {
            throw Bizon365ApiException::forStatus($status, $body);
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @param array<string, scalar|null> $query
     */
    private function url(string $path, array $query, bool $needsProject): string
    {
        $base = self::BASE_URL;
        if ($needsProject) {
            $projectId = trim($this->settings->getProjectId());
            if ($projectId === '') {
                throw Bizon365NotConfiguredException::forProject();
            }
            $base .= rawurlencode($projectId) . '/';
        }

        $url = rtrim($base, '/') . '/' . ltrim($path, '/');
        $query = array_filter($query, static fn (mixed $value): bool => $value !== null && $value !== '');
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    private function limit(int $limit): int
    {
        if ($limit < 1) {
            return self::DEFAULT_LIMIT;
        }

        return min($limit, 100);
    }

    /**
     * @param array<string, mixed> $data
     * @return list<array<string, mixed>>
     */
    private function items(array $data, string $key): array
    {
        $raw = $data[$key] ?? $data['items'] ?? $data['data'] ?? null;
        if (!is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function total(array $data): int
    {
        $total = $data['total'] ?? $data['count'] ?? $data['totalCount'] ?? null;

        if (is_int($total)) {
            return $total;
        }
        if (is_scalar($total)) {
            return (int) $total;
        }

        return count($this->items($data, 'items'));
    }

    private function stream(string $body): \Psr\Http\Message\StreamInterface
    {
        $resource = fopen('php://temp', 'rb+');
        if ($resource === false) {
            throw Bizon365ApiException::transport('cannot create request body');
        }
        fwrite($resource, $body);
        rewind($resource);

        return \GuzzleHttp\Psr7\Utils::streamFor($resource);
    }
}
