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

namespace App\Module\Bank\Infrastructure\Provider;

use App\Module\Bank\Domain\Enum\BankPaymentStatus;
use App\Module\Bank\Domain\Exception\BankAccessDeniedException;
use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use App\Module\Bank\Domain\Exception\BankNotSupportedException;
use App\Module\Bank\Domain\Exception\BankOperationMappingException;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankCorrespondentDto;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Domain\Service\BankOperationDto;
use App\Module\Bank\Domain\Service\BankPaymentOrder;
use App\Module\Bank\Domain\Service\BankPaymentSubmissionResult;
use App\Module\Bank\Domain\Service\BankSettingField;
use App\Shared\Infrastructure\Http\CurlHttpClient;
use App\Shared\Infrastructure\Http\Exception\HttpNetworkException;
use DateTimeImmutable;
use InvalidArgumentException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

use function array_keys;
use function get_debug_type;
use function http_build_query;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function json_last_error_msg;
use function preg_match;
use function sprintf;
use function trim;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Провайдер СберБизнес: корпоративные выписки + справочник контрагентов.
 *
 * Учётные данные и mTLS-сертификаты берутся из подключения (BankCredentials),
 * а не из окружения, поэтому один и тот же провайдер обслуживает все подключения.
 *
 * Единицы суммы: SberAPI возвращает суммы в копейках (целые числа).
 * Дробные значения трактуются как рубли и конвертируются в копейки.
 */
final class SberBankProvider extends AbstractBankProvider
{
    private const CODE = 'sber';

    private const ENDPOINT_STATEMENT = '/fintech/api/v2/statement/transactions';
    private const ENDPOINT_INCREMENT = '/fintech/api/v2/statement/increment';
    private const ENDPOINT_CORRESPONDENTS = '/fintech/api/v1/correspondents/rur';

    private const DEFAULT_BASE_URL = 'https://fintech.sberbank.ru:9443';
    private const DEFAULT_OAUTH_URL = 'https://api.sberbank.ru:8443/prod/tokens/v2/oauth';

    private const MAX_PAGES_PER_DAY = 100;

    private const ACCOUNT_NUMBER_PATTERN = '/^\d{20}$/';

    /** @var array<string, ClientInterface> */
    private array $clientCache = [];

    public function __construct(
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        LoggerInterface $logger,
    ) {
        parent::__construct($httpClient, $requestFactory, $logger);
    }

    public function getCode(): string
    {
        return self::CODE;
    }

    public function getDisplayName(): string
    {
        return 'СберБизнес';
    }

    /**
     * @return list<BankSettingField>
     */
    public function getSettingFields(): array
    {
        return [
            new BankSettingField('client_id', 'Client ID', BankSettingField::TYPE_STRING, required: true),
            new BankSettingField('client_secret', 'Client secret', BankSettingField::TYPE_PASSWORD, required: true, secret: true),
            new BankSettingField('refresh_token', 'Refresh token', BankSettingField::TYPE_PASSWORD, secret: true, placeholder: 'Оставьте пустым, если используется access_token'),
            new BankSettingField(
                'access_token',
                'Access token (альтернатива refresh)',
                BankSettingField::TYPE_PASSWORD,
                secret: true,
                placeholder: 'Оставьте пустым для refresh-потока',
            ),
            new BankSettingField(
                'base_url',
                'Base URL',
                BankSettingField::TYPE_URL,
                placeholder: self::DEFAULT_BASE_URL,
                default: self::DEFAULT_BASE_URL,
            ),
            new BankSettingField(
                'oauth_url',
                'OAuth URL',
                BankSettingField::TYPE_URL,
                placeholder: self::DEFAULT_OAUTH_URL,
                default: self::DEFAULT_OAUTH_URL,
            ),
            new BankSettingField('cert_path', 'Путь к клиентскому сертификату (mTLS)', BankSettingField::TYPE_STRING, placeholder: '/app/certs/sber/client.crt'),
            new BankSettingField('key_path', 'Путь к приватному ключу (mTLS)', BankSettingField::TYPE_STRING, placeholder: '/app/certs/sber/client.key'),
            new BankSettingField('ca_path', 'Промежуточный CA', BankSettingField::TYPE_STRING, placeholder: '/app/certs/sber/ca.crt'),
        ];
    }

    public function authenticate(BankCredentials $credentials): BankAccessToken
    {
        $refreshToken = $credentials->get('refresh_token');
        if ($refreshToken !== null && trim($refreshToken) !== '') {
            try {
                return new BankAccessToken($this->refreshAccessToken($credentials, $refreshToken));
            } catch (BankAuthenticationException $e) {
                $accessToken = $credentials->get('access_token');
                if ($accessToken !== null && trim($accessToken) !== '') {
                    $this->logger->warning(
                        'Sber token refresh failed, falling back to stored access token.',
                        ['error' => $e->getMessage()],
                    );

                    return new BankAccessToken($accessToken);
                }

                throw $e;
            }
        }

        $accessToken = $credentials->get('access_token');
        if ($accessToken !== null && trim($accessToken) !== '') {
            return new BankAccessToken($accessToken);
        }

        throw BankAuthenticationException::forMissingCredentials();
    }

    public function fetchStatement(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountNumber,
        DateTimeImmutable $statementDate,
    ): iterable {
        $this->assertAccountNumber($accountNumber);

        $client = $this->clientFor($credentials);
        $page = 1;
        $hasNext = true;

        while ($hasNext && $page <= self::MAX_PAGES_PER_DAY) {
            $request = $this->createApiRequest(
                $credentials,
                'GET',
                self::ENDPOINT_STATEMENT,
                $accessToken->getValue(),
                [
                    'accountNumber' => $accountNumber,
                    'statementDate' => $statementDate->format('Y-m-d'),
                    'page' => $page,
                ],
            );

            $data = $this->decode($this->request($request, $client), $request);

            $rawOperations = $data['operations'] ?? null;
            if (is_array($rawOperations)) {
                foreach ($rawOperations as $raw) {
                    if (is_array($raw)) {
                        /** @var array<string, mixed> $raw */
                        yield $this->mapOperation($raw);
                    }
                }
            }

            $hasNext = $this->hasNextPage($data);

            ++$page;
        }

        if ($hasNext && $page > self::MAX_PAGES_PER_DAY) {
            $this->logger->warning('Sber statement pagination limit reached', [
                'account' => $accountNumber,
                'date' => $statementDate->format('Y-m-d'),
                'pageLimit' => self::MAX_PAGES_PER_DAY,
            ]);
        }
    }

    public function fetchIncrement(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountNumber,
        ?string $lastModifyDate = null,
    ): iterable {
        $this->assertAccountNumber($accountNumber);

        $params = ['accountNumber' => $accountNumber];
        if ($lastModifyDate !== null) {
            $params['lastModifyDate'] = $lastModifyDate;
        }

        $client = $this->clientFor($credentials);
        $request = $this->createApiRequest(
            $credentials,
            'GET',
            self::ENDPOINT_INCREMENT,
            $accessToken->getValue(),
            $params,
        );

        $data = $this->decode($this->request($request, $client), $request);

        $rawOperations = $data['operations'] ?? null;
        if (is_array($rawOperations)) {
            foreach ($rawOperations as $raw) {
                if (is_array($raw)) {
                    /** @var array<string, mixed> $raw */
                    yield $this->mapOperation($raw);
                }
            }
        }
    }

    public function fetchCorrespondents(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
    ): iterable {
        $client = $this->clientFor($credentials);
        $request = $this->createApiRequest(
            $credentials,
            'GET',
            self::ENDPOINT_CORRESPONDENTS,
            $accessToken->getValue(),
        );

        $data = $this->decode($this->request($request, $client), $request);

        $rawList = $data['data'] ?? $data['correspondents'] ?? $data;
        if (!is_array($rawList)) {
            $this->logger->warning('Unexpected correspondents response structure', [
                'keys' => array_keys($data),
            ]);

            return;
        }

        foreach ($rawList as $raw) {
            if (!is_array($raw)) {
                continue;
            }

            /** @var array<string, mixed> $raw */
            if (!isset($raw['id']) && !isset($raw['correspondentId'])) {
                continue;
            }

            $dto = $this->mapCorrespondent($raw);
            if ($dto->getName() === null || $dto->getName() === '') {
                $this->logger->warning('Skipping correspondent without name', [
                    'externalId' => $dto->getExternalId(),
                ]);

                continue;
            }

            yield $dto;
        }
    }

    /**
     * Приём платежей в СберБизнес API не подключён: передача «на исполнение»
     * доступна через канал выгрузки файлом (`file_1c`) или webhook.
     */
    public function submitPayment(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        BankPaymentOrder $order,
    ): BankPaymentSubmissionResult {
        throw BankNotSupportedException::create(
            'СберБизнес: передача платежей через API не поддерживается, используйте канал «Файл 1С».',
        );
    }

    /**
     * Опрос статуса платежа недоступен (см. `submitPayment`).
     */
    public function paymentStatus(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $externalId,
    ): ?BankPaymentStatus {
        throw BankNotSupportedException::create(
            'СберБизнес: опрос статуса платежа не поддерживается.',
        );
    }

    public function supportsPaymentStatusPoll(): bool
    {
        return false;
    }

    private function refreshAccessToken(BankCredentials $credentials, string $refreshToken): string
    {
        $client = $this->clientFor($credentials);
        $oauthUrl = $credentials->get('oauth_url') ?: self::DEFAULT_OAUTH_URL;

        $request = $this->requestFactory->createRequest('POST', $oauthUrl)
            ->withHeader('Accept', 'application/json')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded');

        $body = http_build_query([
            'client_id' => $credentials->get('client_id') ?? '',
            'client_secret' => $credentials->get('client_secret') ?? '',
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'scope' => 'openid',
        ]);
        $request->getBody()->write($body);

        $response = $this->request($request, $client);

        if ($response->getStatusCode() !== 200) {
            $this->logger->error('Sber OAuth refresh failed', [
                'statusCode' => $response->getStatusCode(),
            ]);

            throw BankAuthenticationException::forRefreshFailed();
        }

        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data) || !isset($data['access_token']) || !is_string($data['access_token'])) {
            $this->logger->error('Sber OAuth refresh returned malformed payload');

            throw BankAuthenticationException::forRefreshFailed();
        }

        return $data['access_token'];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response, RequestInterface $request): array
    {
        $statusCode = $response->getStatusCode();

        if ($statusCode === 401) {
            throw BankAuthenticationException::forExpiredToken();
        }

        if ($statusCode === 403) {
            throw BankAccessDeniedException::forScope();
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            throw new HttpNetworkException(
                $request,
                sprintf('Sber API returned HTTP %d.', $statusCode),
                $statusCode,
            );
        }

        $decoded = json_decode((string) $response->getBody(), true);
        if (!is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @param array<string, string|int> $query
     */
    private function createApiRequest(
        BankCredentials $credentials,
        string $method,
        string $path,
        string $accessToken,
        array $query = [],
    ): RequestInterface {
        $baseUrl = $credentials->get('base_url') ?: self::DEFAULT_BASE_URL;
        $uri = $baseUrl . $path;
        if ($query !== []) {
            $uri .= '?' . http_build_query($query);
        }

        return $this->requestFactory->createRequest($method, $uri)
            ->withHeader('Authorization', 'Bearer ' . $accessToken)
            ->withHeader('X-IBM-Client-Id', $credentials->get('client_id') ?? '')
            ->withHeader('X-IBM-Client-Secret', $credentials->get('client_secret') ?? '')
            ->withHeader('Accept', 'application/json');
    }

    /**
     * Клиент с mTLS из подключения (иначе — базовый PSR-18 клиент).
     * Кэшируется по набору (cert, key, ca), чтобы не создавать curl-хэндл на каждый запрос.
     */
    private function clientFor(BankCredentials $credentials): ClientInterface
    {
        $cert = $credentials->get('cert_path');
        $key = $credentials->get('key_path');
        $ca = $credentials->get('ca_path');

        if ($cert === null && $key === null && $ca === null) {
            return $this->httpClient;
        }

        $cacheKey = sprintf('%s|%s|%s', $cert ?? '', $key ?? '', $ca ?? '');

        return $this->clientCache[$cacheKey]
            ??= new CurlHttpClient($cert, $key, $ca);
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function mapOperation(array $raw): BankOperationDto
    {
        $operationId = $this->str($raw, 'operationId');
        if ($operationId === null || $operationId === '') {
            $this->logger->error('Sber operation without operationId', ['raw' => $raw]);

            throw new BankOperationMappingException('Sber operation without operationId.');
        }

        $date = $this->parseOperationDate($raw, $operationId);

        return new BankOperationDto(
            $operationId,
            $date,
            $this->toKopecks($raw['amount'] ?? 0),
            $this->str($raw, 'payerName'),
            $this->str($raw, 'recipientName'),
            $this->str($raw, 'paymentPurpose'),
            $this->str($raw, 'payerInn'),
            $this->str($raw, 'recipientInn'),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function parseOperationDate(array $raw, string $operationId): DateTimeImmutable
    {
        $rawDate = $raw['operationDate'] ?? null;
        if (!is_string($rawDate) || $rawDate === '') {
            $this->logger->error('Sber operation without operationDate', [
                'operationId' => $operationId,
            ]);

            throw new BankOperationMappingException('Sber operation without operationDate.');
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate);
        if ($parsed === false) {
            $this->logger->error('Cannot parse Sber operation date', [
                'operationId' => $operationId,
                'rawDate' => $rawDate,
            ]);

            throw new BankOperationMappingException('Invalid Sber operation date: ' . $rawDate);
        }

        return $parsed;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function mapCorrespondent(array $raw): BankCorrespondentDto
    {
        $account = $raw['account'] ?? $raw['accountNumber'] ?? null;

        return new BankCorrespondentDto(
            isset($raw['id'])
                ? (string) $raw['id']
                : (isset($raw['correspondentId']) ? (string) $raw['correspondentId'] : null),
            $this->str($raw, 'name') ?? $this->str($raw, 'correspondentName'),
            $this->str($raw, 'inn'),
            $this->str($raw, 'kpp'),
            $this->str($raw, 'ogrn'),
            is_string($account) ? $account : null,
            $this->str($raw, 'bankName'),
            $this->str($raw, 'bic') ?? $this->str($raw, 'bik'),
            $this->str($raw, 'corrAccount') ?? $this->str($raw, 'correspondentAccount'),
            $this->encodeRawPayload($raw),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function encodeRawPayload(array $raw): ?string
    {
        $encoded = json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            $this->logger->warning('Cannot encode correspondent payload', [
                'error' => json_last_error_msg(),
            ]);

            return null;
        }

        return $encoded;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hasNextPage(array $data): bool
    {
        if (!isset($data['links']) || !is_array($data['links'])) {
            return false;
        }

        foreach ($data['links'] as $link) {
            if (is_array($link) && ($link['rel'] ?? null) === 'next') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function str(array $raw, string $key): ?string
    {
        $value = $raw[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    private function assertAccountNumber(string $accountNumber): void
    {
        if (preg_match(self::ACCOUNT_NUMBER_PATTERN, $accountNumber) !== 1) {
            throw new InvalidArgumentException('Invalid Sber account number format (expected 20 digits).');
        }
    }

    /**
     * Единицы суммы: SberAPI возвращает суммы в копейках (целые числа).
     * Строковые числа трактуются как копейки. Дробные значения не ожидаются
     * (игнорируются с ошибкой в лог, чтобы не потерять деньги по эвристике).
     */
    private function toKopecks(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '' && is_numeric($value)) {
            // Строковое число: парсим как int (копейки)
            return (int) $value;
        }

        $this->logger->error('Unexpected Sber amount type', [
            'type' => get_debug_type($value),
            'value' => $value,
        ]);

        throw new BankOperationMappingException(
            'Unexpected Sber amount type: ' . get_debug_type($value),
        );
    }
}