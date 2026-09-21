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

use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentDto;
use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentFetcherInterface;
use App\Module\SberStatement\Domain\Service\SberAccessTokenProviderInterface;
use App\Module\SberStatement\Domain\Service\SberIncrementResult;
use App\Module\SberStatement\Domain\Service\SberOperation;
use App\Module\SberStatement\Domain\Service\SberStatementFetcherInterface;
use App\Module\SberStatement\Domain\Service\SberStatementPage;
use App\Shared\Domain\Exception\SberAuthenticationException;
use App\Shared\Infrastructure\Http\Exception\SberNetworkException;
use DateTimeImmutable;
use DateTimeInterface;
use HttpSoft\Message\Stream;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

use function array_key_exists;
use function curl_close;
use function curl_errno;
use function curl_error;
use function curl_exec;
use function curl_getinfo;
use function curl_init;
use function curl_setopt_array;
use function is_array;
use function is_string;

/**
 * Общий HTTP-клиент SberAPI.
 *
 * Инкапсулирует OAuth (refresh) токен, mTLS (сертификаты), rate limiting
 * (5 TPS: пауза 200 мс после каждого запроса) и экспоненциальный backoff
 * при 429 (до 3 попыток). Мост между двумя модулями SberStatement
 * и SberCorrespondent через реализуемые контракты.
 */
final class SberApiClient implements ClientInterface, SberStatementFetcherInterface, SberCorrespondentFetcherInterface, SberAccessTokenProviderInterface
{
    private const MAX_RATE_RETRIES = 3;
    private const RATE_LIMIT_PAUSE_US = 200000;

    private const ENDPOINT_STATEMENT = '/fintech/api/v2/statement/transactions';
    private const ENDPOINT_INCREMENT = '/fintech/api/v2/statement/increment';
    private const ENDPOINT_CORRESPONDENTS = '/fintech/api/v1/correspondents/rur';

    private ?string $currentAccessToken = null;

    public function __construct(
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly string $baseUrl,
        private readonly string $oauthUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken = '',
        private readonly ?string $initialAccessToken = null,
        private readonly ?string $certPath = null,
        private readonly ?string $keyPath = null,
        private readonly ?string $caPath = null,
    ) {
    }

    public function getAccessToken(): string
    {
        if ($this->initialAccessToken !== null && $this->initialAccessToken !== '') {
            return $this->initialAccessToken;
        }

        if ($this->currentAccessToken !== null) {
            return $this->currentAccessToken;
        }

        if ($this->refreshToken === '') {
            throw SberAuthenticationException::forMissingCredentials();
        }

        $this->currentAccessToken = $this->refreshAccessToken();

        return $this->currentAccessToken;
    }

    /**
     * PSR-18.
     */
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $attempt = 0;

        do {
            $response = $this->performRequest($request);
            ++$attempt;

            if ($response->getStatusCode() !== 429) {
                usleep(self::RATE_LIMIT_PAUSE_US);

                return $response;
            }

            usleep($this->retryDelay($attempt));
        } while ($attempt < self::MAX_RATE_RETRIES);

        usleep(self::RATE_LIMIT_PAUSE_US);

        return $response;
    }

    public function fetchTransactions(
        string $accessToken,
        string $accountNumber,
        DateTimeImmutable $statementDate,
        int $page = 1,
    ): SberStatementPage {
        $request = $this->createApiRequest(
            'GET',
            self::ENDPOINT_STATEMENT,
            $accessToken,
            [
                'accountNumber' => $accountNumber,
                'statementDate' => $statementDate->format('Y-m-d'),
                'page' => $page,
            ],
        );

        $data = $this->decode($this->sendRequest($request), $request);

        $operations = [];
        $rawOperations = $data['operations'] ?? null;
        if (is_array($rawOperations)) {
            foreach ($rawOperations as $raw) {
                if (is_array($raw)) {
                    $operations[] = $this->mapOperation($raw);
                }
            }
        }

        $hasNext = false;
        if (isset($data['links']) && is_array($data['links'])) {
            foreach ($data['links'] as $link) {
                if (is_array($link) && ($link['rel'] ?? null) === 'next') {
                    $hasNext = true;
                    break;
                }
            }
        }

        return new SberStatementPage($operations, $hasNext);
    }

    public function fetchIncrement(
        string $accessToken,
        string $accountNumber,
        ?string $lastModifyDate = null,
    ): SberIncrementResult {
        $params = ['accountNumber' => $accountNumber];
        if ($lastModifyDate !== null) {
            $params['lastModifyDate'] = $lastModifyDate;
        }

        $request = $this->createApiRequest(
            'GET',
            self::ENDPOINT_INCREMENT,
            $accessToken,
            $params,
        );

        $data = $this->decode($this->sendRequest($request), $request);

        $operations = [];
        $rawOperations = $data['operations'] ?? null;
        if (is_array($rawOperations)) {
            foreach ($rawOperations as $raw) {
                if (is_array($raw)) {
                    $operations[] = $this->mapOperation($raw);
                }
            }
        }

        $lastModify = null;
        if (isset($data['lastModifyDate']) && is_string($data['lastModifyDate'])) {
            $parsed = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $data['lastModifyDate']);
            $lastModify = $parsed !== false ? $parsed : null;
        }

        return new SberIncrementResult($operations, $lastModify);
    }

    public function fetchCorrespondents(string $accessToken): array
    {
        $request = $this->createApiRequest('GET', self::ENDPOINT_CORRESPONDENTS, $accessToken);

        $data = $this->decode($this->sendRequest($request), $request);

        $rawList = $data['data'] ?? $data['correspondents'] ?? $data;
        if (!is_array($rawList)) {
            return [];
        }

        // Ответ может приходить как список объектов, либо как объект с числовыми ключами.
        $correspondents = [];
        foreach ($rawList as $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $hasId = array_key_exists('correspondentId', $raw) || isset($raw['id']);
            if (!$hasId) {
                continue;
            }

            $correspondents[] = $this->mapCorrespondent($raw);
        }

        return $correspondents;
    }

    private function performRequest(RequestInterface $request): ResponseInterface
    {
        $ch = curl_init((string) $request->getUri());
        if ($ch === false) {
            throw new SberNetworkException($request, 'Unable to initialize cURL.', 0);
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

            throw new SberNetworkException($request, $error, $errno);
        }

        if (!is_string($body)) {
            curl_close($ch);

            throw new SberNetworkException($request, 'Unexpected cURL response.', 0);
        }

        $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $stream = new Stream();
        $stream->write($body);
        $stream->rewind();

        return new \HttpSoft\Message\Response($statusCode, $headers, $stream);
    }

    private function decode(ResponseInterface $response, RequestInterface $request): array
    {
        if ($response->getStatusCode() === 401) {
            throw SberAuthenticationException::forExpiredToken();
        }

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw new SberNetworkException(
                $request,
                'Sber API returned HTTP ' . $response->getStatusCode() . '.',
                $response->getStatusCode(),
            );
        }

        $decoded = json_decode((string) $response->getBody(), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function createApiRequest(
        string $method,
        string $path,
        string $accessToken,
        array $query = [],
    ): RequestInterface {
        $uri = $this->baseUrl . $path;
        if ($query !== []) {
            $uri .= '?' . http_build_query($query);
        }

        $request = $this->requestFactory->createRequest($method, $uri)
            ->withHeader('Authorization', 'Bearer ' . $accessToken)
            ->withHeader('X-IBM-Client-Id', $this->clientId)
            ->withHeader('X-IBM-Client-Secret', $this->clientSecret)
            ->withHeader('Accept', 'application/json');

        return $request;
    }

    private function refreshAccessToken(): string
    {
        $request = $this->requestFactory->createRequest('POST', $this->oauthUrl)
            ->withHeader('Accept', 'application/json')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded');

        $body = http_build_query([
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'grant_type' => 'refresh_token',
            'refresh_token' => $this->refreshToken,
            'scope' => 'openid',
        ]);
        $request->getBody()->write($body);

        $response = $this->performRequest($request);

        if ($response->getStatusCode() !== 200) {
            throw SberAuthenticationException::forRefreshFailed();
        }

        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data) || !isset($data['access_token']) || !is_string($data['access_token'])) {
            throw SberAuthenticationException::forRefreshFailed();
        }

        return $data['access_token'];
    }

    private function mapOperation(array $raw): SberOperation
    {
        $amount = $this->toKopecks($raw['amount'] ?? 0);

        $payerInn = isset($raw['payerInn']) && is_string($raw['payerInn']) ? $raw['payerInn'] : null;
        $recipientInn = isset($raw['recipientInn']) && is_string($raw['recipientInn']) ? $raw['recipientInn'] : null;

        $date = new DateTimeImmutable();
        if (isset($raw['operationDate'])) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $raw['operationDate']);
            if ($parsed !== false) {
                $date = $parsed;
            }
        }

        return new SberOperation(
            (string) ($raw['operationId'] ?? ''),
            $date,
            $amount,
            isset($raw['payerName']) && is_string($raw['payerName']) ? $raw['payerName'] : null,
            isset($raw['recipientName']) && is_string($raw['recipientName']) ? $raw['recipientName'] : null,
            isset($raw['paymentPurpose']) && is_string($raw['paymentPurpose']) ? $raw['paymentPurpose'] : null,
            $payerInn,
            $recipientInn,
        );
    }

    private function mapCorrespondent(array $raw): SberCorrespondentDto
    {
        $account = $raw['account'] ?? $raw['accountNumber'] ?? null;

        return new SberCorrespondentDto(
            isset($raw['id']) ? (string) $raw['id'] : (isset($raw['correspondentId']) ? (string) $raw['correspondentId'] : null),
            isset($raw['name']) ? (string) $raw['name'] : (isset($raw['correspondentName']) ? (string) $raw['correspondentName'] : null),
            isset($raw['inn']) ? (string) $raw['inn'] : null,
            isset($raw['kpp']) ? (string) $raw['kpp'] : null,
            isset($raw['ogrn']) ? (string) $raw['ogrn'] : null,
            is_string($account) ? $account : null,
            isset($raw['bankName']) ? (string) $raw['bankName'] : null,
            isset($raw['bic']) ? (string) $raw['bic'] : (isset($raw['bik']) ? (string) $raw['bik'] : null),
            isset($raw['corrAccount']) ? (string) $raw['corrAccount'] : (isset($raw['correspondentAccount']) ? (string) $raw['correspondentAccount'] : null),
            json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null,
        );
    }

    /**
     * Единицы суммы: целые числа трактуются как копейки (per TZ), дробные —
     * переводятся из рублей в копейки.
     */
    private function toKopecks(mixed $value): int
    {
        $float = (float) $value;

        if (abs($float - round($float)) < 0.000001) {
            return (int) $float;
        }

        return (int) round($float * 100);
    }

    private function retryDelay(int $attempt): int
    {
        return (int) round(500000 * (2 ** ($attempt - 1)));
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