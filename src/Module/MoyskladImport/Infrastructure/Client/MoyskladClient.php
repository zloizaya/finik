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

namespace App\Module\MoyskladImport\Infrastructure\Client;

use App\Module\MoyskladImport\Application\Service\MoyskladFileLogger;
use App\Module\MoyskladImport\Application\Service\MoyskladSettingsServiceInterface;
use App\Module\MoyskladImport\Domain\Exception\MoyskladClientException;
use App\Module\MoyskladImport\Domain\Exception\MoyskladConfigurationException;
use App\Module\MoyskladImport\Domain\Service\MoyskladClientInterface;
use App\Shared\Domain\Network\UrlGuard;
use InvalidArgumentException;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

use function array_key_exists;
use function base64_encode;
use function count;
use function ctype_digit;
use function dirname;
use function gzdecode;
use function in_array;
use function http_build_query;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function json_decode;
use function ltrim;
use function max;
use function min;
use function parse_url;
use function preg_match;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function substr;
use function trim;
use function usleep;

use const PHP_QUERY_RFC3986;

final class MoyskladClient implements MoyskladClientInterface
{
    private const MAX_BODY_PREVIEW = 500;

    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly MoyskladSettingsServiceInterface $settings,
        private readonly MoyskladFileLogger $logger,
        private readonly int $maxAttempts = 3,
        private readonly int $retryBaseDelayMs = 200,
        private readonly int $retryMaxDelayMs = 5000,
        private readonly int $maxRedirects = 5,
        private readonly int $maxPageLimit = 1000,
    ) {
        if ($this->maxAttempts < 1) {
            throw new InvalidArgumentException('maxAttempts must be >= 1');
        }
        if ($this->maxPageLimit < 1) {
            throw new InvalidArgumentException('maxPageLimit must be >= 1');
        }
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        $baseUrl = rtrim($this->settings->getBaseUrl(), '/');
        $url = preg_match('#^https?://#i', $path) === 1
            ? $path
            : $baseUrl . '/' . ltrim($path, '/');

        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        if ($queryString !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?') . $queryString;
        }

        $this->assertSafeUrl($url);

        return $this->requestJson($url, $this->authorizationHeader());
    }

    /**
     * @param array<string, mixed> $query
     * @return iterable<int, array<string, mixed>>
     */
    public function fetchAll(string $entity, array $query = []): iterable
    {
        $baseQuery = $query;
        $hasExpandOrFields = array_key_exists('expand', $baseQuery) || array_key_exists('fields', $baseQuery);
        $entityKey = strtolower(ltrim($entity, '/'));
        $isDocumentEntity = in_array($entityKey, ['invoiceout', 'invoicein', 'paymentin', 'paymentout', 'demand'], true);
        $maxLimit = ($hasExpandOrFields || $isDocumentEntity) ? min(100, $this->maxPageLimit) : $this->maxPageLimit;

        $pageLimit = $maxLimit;
        if (array_key_exists('limit', $baseQuery)) {
            $requested = $baseQuery['limit'];
            if (is_int($requested) && $requested > 0) {
                $pageLimit = min($requested, $maxLimit);
            } elseif (is_string($requested) && ctype_digit($requested) && (int) $requested > 0) {
                $pageLimit = min((int) $requested, $maxLimit);
            }
        }
        unset($baseQuery['limit'], $baseQuery['offset']);

        $offset = 0;
        while (true) {
            $pageQuery = $baseQuery;
            $pageQuery['limit'] = $pageLimit;
            $pageQuery['offset'] = $offset;
            $page = $this->get('entity/' . ltrim($entity, '/'), $pageQuery);

            $rows = $page['rows'] ?? null;
            if (!is_array($rows)) {
                throw MoyskladClientException::invalidResponse('Ответ МойСклад не содержит массива rows.');
            }

            $received = 0;
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    throw MoyskladClientException::invalidResponse('Элемент rows МойСклад имеет неверный формат.');
                }
                /** @var array<string, mixed> $row */
                $received++;
                yield $row;
            }

            $metaRaw = $page['meta'] ?? null;
            $meta = is_array($metaRaw) ? $metaRaw : [];
            $size = array_key_exists('size', $meta) ? $meta['size'] : null;
            $nextOffset = $offset + $received;

            if ($received === 0 || $received < $pageLimit) {
                break;
            }
            if (is_int($size) && $nextOffset >= $size) {
                break;
            }
            if (is_numeric($size) && $nextOffset >= (int) $size) {
                break;
            }

            unset($row, $rows, $page, $metaRaw, $meta, $pageQuery);
            $offset = $nextOffset;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function requestJson(string $url, string $authorization): array
    {
        $currentUrl = $url;
        $redirects = 0;

        while (true) {
            $response = $this->sendWithRetry($currentUrl, $authorization);
            $status = $response->getStatusCode();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = trim($response->getHeaderLine('Location'));
                if ($location === '') {
                    throw MoyskladClientException::invalidResponse(
                        sprintf('Редирект МойСклад %d без Location.', $status),
                    );
                }
                if ($redirects >= $this->maxRedirects) {
                    throw MoyskladClientException::invalidResponse(
                        sprintf('Превышено число редиректов МойСклад (%d).', $this->maxRedirects),
                    );
                }
                $redirects++;
                $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);
                $this->assertSafeUrl($currentUrl);
                continue;
            }

            $body = (string) $response->getBody();
            if ($status < 200 || $status >= 300) {
                throw MoyskladClientException::forStatus($status, substr($body, 0, self::MAX_BODY_PREVIEW));
            }

            $encoding = strtolower($response->getHeaderLine('Content-Encoding'));
            unset($response);
            if ($encoding !== '' && str_contains($encoding, 'gzip')) {
                $decoded = @gzdecode($body);
                if ($decoded === false) {
                    throw MoyskladClientException::invalidResponse('Не удалось распаковать gzip-ответ МойСклад.');
                }
                $body = $decoded;
            unset($decoded);
            }

            if (trim($body) === '') {
                return [];
            }

            try {
                $decodedJson = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw MoyskladClientException::invalidResponse(
                    'Некорректный JSON в ответе МойСклад: ' . $e->getMessage(),
                );
            }

            if (!is_array($decodedJson)) {
                throw MoyskladClientException::invalidResponse('Ответ МойСклад не является JSON-объектом.');
            }

            /** @var array<string, mixed> $decodedJson */
            unset($body);
        return $decodedJson;
        }
    }

    private function sendWithRetry(string $url, string $authorization): ResponseInterface
    {
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                $response = $this->httpClient->sendRequest($this->buildRequest($url, $authorization));
            } catch (ClientExceptionInterface $e) {
                if ($attempt < $this->maxAttempts) {
                    $delay = $this->backoffDelayMs($attempt);
                    $this->logger->warning('Повтор запроса к МойСклад после транспортной ошибки', [
                        'attempt' => $attempt,
                        'delayMs' => $delay,
                        'url' => $url,
                        'error' => $e->getMessage(),
                    ]);
                    $this->sleepMs($delay);
                    continue;
                }
                throw MoyskladClientException::transportError($e->getMessage());
            }

            $status = $response->getStatusCode();
            if ($status === 429 && $attempt < $this->maxAttempts) {
                $retryAfter = trim($response->getHeaderLine('X-Lognex-Retry-After'));
                $delay = is_numeric($retryAfter) && (int) $retryAfter >= 0
                    ? (int) $retryAfter
                    : $this->backoffDelayMs($attempt);
                $delay = min($delay, $this->retryMaxDelayMs);
                $this->logger->warning('Лимит запросов МойСклад (429), повтор', [
                    'attempt' => $attempt,
                    'delayMs' => $delay,
                    'url' => $url,
                ]);
                $this->sleepMs($delay);
                continue;
            }

            if ($status >= 500 && $status <= 599 && $attempt < $this->maxAttempts) {
                $delay = $this->backoffDelayMs($attempt);
                $this->logger->warning('Ошибка сервера МойСклад, повтор', [
                    'attempt' => $attempt,
                    'status' => $status,
                    'delayMs' => $delay,
                    'url' => $url,
                ]);
                $this->sleepMs($delay);
                continue;
            }

            return $response;
        }
    }

    private function buildRequest(string $url, string $authorization): RequestInterface
    {
        return $this->requestFactory
            ->createRequest('GET', $url)
            ->withHeader('Accept', 'application/json;charset=utf-8')
            ->withHeader('Accept-Encoding', 'gzip')
            ->withHeader('Authorization', $authorization);
    }

    private function authorizationHeader(): string
    {
        $token = $this->settings->getToken();
        if ($token !== null && trim($token) !== '') {
            return 'Bearer ' . trim($token);
        }

        $login = $this->settings->getLogin();
        $password = $this->settings->getPassword();
        if ($login !== null && $password !== null) {
            return 'Basic ' . base64_encode($login . ':' . $password);
        }

        throw new MoyskladConfigurationException(
            'Не настроена авторизация МойСклад: задайте MOYSKLAD_TOKEN или MOYSKLAD_LOGIN/MOYSKLAD_PASSWORD.',
        );
    }

    private function assertSafeUrl(string $url): void
    {
        try {
            UrlGuard::assertSafeExternalUrl($url);
        } catch (InvalidArgumentException $e) {
            throw new MoyskladConfigurationException('Недопустимый URL МойСклад: ' . $e->getMessage(), 0, $e);
        }
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($baseUrl);
        if ($parts === false) {
            throw MoyskladClientException::invalidResponse('Некорректный URL для редиректа МойСклад.');
        }

        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $origin = $scheme . '://' . $host . $port;

        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }

        $path = $parts['path'] ?? '/';
        $dir = rtrim(dirname($path), '/');

        return $origin . ($dir === '' ? '' : $dir) . '/' . ltrim($location, '/');
    }

    private function backoffDelayMs(int $attempt): int
    {
        $factor = 1 << max(0, $attempt - 1);

        return min($this->retryMaxDelayMs, $this->retryBaseDelayMs * $factor);
    }

    private function sleepMs(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }
}
