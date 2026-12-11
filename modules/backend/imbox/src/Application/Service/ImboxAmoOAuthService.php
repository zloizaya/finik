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

namespace App\Module\Imbox\Application\Service;

use App\Module\Crm\Domain\Service\AmoAccountGatewayInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\ValueObject\AmoOAuthCredentials;
use App\Module\Imbox\Domain\Entity\ImboxAmoOAuthToken;
use App\Module\Imbox\Domain\Enum\AmoOAuthStatus;
use App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException;
use App\Module\Imbox\Domain\Repository\ImboxAmoOAuthTokenRepositoryInterface;
use App\Module\Imbox\Domain\Service\AmoAccessTokenScopeParser;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthAccessToken;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthCallbackResult;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthConfig;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthConnectionState;
use App\Shared\Security\SecretBox;
use DateTimeImmutable;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Throwable;

use function array_filter;
use function array_values;
use function bin2hex;
use function hash;
use function hash_equals;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function json_decode;
use function json_encode;
use function max;
use function mb_substr;
use function parse_url;
use function preg_split;
use function random_bytes;
use function rtrim;
use function str_contains;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function time;
use function trim;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_URL_HOST;

/**
 * OAuth 2.0-подключение Imbox к amoCRM.
 *
 * client_id/client_secret читаются из настроек подключения CRM, redirect URI
 * вычисляется из запроса и сохраняется вместе с state. Access и refresh
 * токены шифруются {@see SecretBox}; долгоживущий токен миграции не меняется.
 */
final readonly class ImboxAmoOAuthService implements ImboxAmoOAuthServiceInterface
{
    private const STATE_TTL_MINUTES = 15;

    private const DEFAULT_TOKEN_TTL_SECONDS = 86400;

    private const REFRESH_SKEW_SECONDS = 60;

    private const SCOPE_UNKNOWN_ERROR = 'Не удалось определить фактические scope OAuth-токена amoCRM. Авторизуйте интеграцию заново.';

    private const SCOPE_MISSING_ERROR = 'OAuth-токен amoCRM не содержит scope external_chat_history. Авторизуйте интеграцию заново и разрешите доступ к истории чатов.';

    private const SCOPE_REJECTED_ERROR = 'amoCRM отклонил OAuth scope external_chat_history (403 Invalid scope). Авторизуйте интеграцию заново.';

    public function __construct(
        private ImboxAmoOAuthTokenRepositoryInterface $tokens,
        private AmoConnectionServiceInterface $connection,
        private AmoOAuthConfig $config,
        private SecretBox $secretBox,
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private AmoAccountGatewayInterface $accountGateway,
        private AmoAccessTokenScopeParser $scopeParser,
    ) {}

    public function getStatus(): AmoOAuthConnectionState
    {
        $credentials = $this->connection->getOAuthCredentials();
        $configured = $credentials !== null;
        $token = $this->tokens->find();
        $scopes = $token?->getScopes() ?? [];
        $scopeVerified = false;

        if ($token !== null
            && $token->hasAccessToken()
            && $token->getStatus() !== AmoOAuthStatus::Invalid
        ) {
            $accessToken = $this->decrypt($token->getAccessTokenEncrypted());
            $actualScopes = $accessToken === null ? null : $this->resolveActualScopes($token, $accessToken);

            if ($actualScopes === null) {
                $scopes = [];
                $this->applyScopeState($token, null);
            } else {
                $scopes = $actualScopes;
                $scopeVerified = true;
                $this->applyScopeState($token, $actualScopes);
            }
        }

        $hasChatScope = $scopeVerified && in_array(AmoOAuthConfig::CHAT_HISTORY_SCOPE, $scopes, true);
        $status = $token?->getStatus() ?? AmoOAuthStatus::Disconnected;
        $reauthRequired = !$configured
            || $token === null
            || !$token->hasAccessToken()
            || !$hasChatScope
            || $status === AmoOAuthStatus::Invalid;

        return new AmoOAuthConnectionState(
            configured: $configured,
            missingConfiguration: $configured ? [] : $this->missingConfiguration(),
            status: $status->value,
            accountId: $token?->getAccountId(),
            subdomain: $token?->getSubdomain(),
            tokenMask: $token?->getTokenMask(),
            scopes: $scopes,
            hasChatHistoryScope: $hasChatScope,
            accessExpiresAt: $token?->getAccessExpiresAt(),
            lastError: $token?->getLastError(),
            reauthRequired: $reauthRequired,
        );
    }

    public function authorizeUrl(
        ?int $userId,
        string $redirectUri,
        string $frontendReturnUrl,
    ): string {
        $credentials = $this->oauthCredentialsOrFail();

        $state = bin2hex(random_bytes(32));
        $token = $this->tokens->find() ?? new ImboxAmoOAuthToken($userId);
        $token->beginAuthorization(
            hash('sha256', $state),
            (new DateTimeImmutable())->modify('+' . self::STATE_TTL_MINUTES . ' minutes'),
            $redirectUri,
            $frontendReturnUrl,
        );
        $this->tokens->save($token);

        return $this->config->authorizeUrl(
            $credentials->clientId,
            $redirectUri,
            $state,
        );
    }

    public function handleCallback(
        string $state,
        string $code,
        ?string $referer = null,
        ?string $error = null,
    ): AmoOAuthCallbackResult {
        $credentials = $this->oauthCredentialsOrFail();
        $token = $this->tokens->find();
        if ($token === null || !$this->isStateValid($token, $state)) {
            throw ImboxAmoOAuthException::invalidState();
        }

        $redirectUri = $token->getStateRedirectUri();
        $frontendReturnUrl = $token->getStateFrontendUrl();
        if ($redirectUri === null || trim($redirectUri) === ''
            || $frontendReturnUrl === null || trim($frontendReturnUrl) === ''
        ) {
            throw ImboxAmoOAuthException::invalidState();
        }

        // state одноразовый: повторный callback с тем же state не пройдёт.
        $token->clearAuthorizationState();
        $this->tokens->save($token);

        if ($error !== null && trim($error) !== '') {
            $token->markInvalid('amoCRM отклонил авторизацию: ' . trim($error));
            $this->tokens->save($token);

            throw ImboxAmoOAuthException::callbackFailed('amoCRM вернул ошибку: ' . trim($error) . '.');
        }

        $code = trim($code);
        if ($code === '') {
            $this->tokens->save($token);

            throw ImboxAmoOAuthException::callbackFailed('amoCRM не передал код авторизации.');
        }

        $domain = $this->resolveAccountDomain($referer, $token);
        $payload = $this->requestToken($domain, [
            'client_id' => $credentials->clientId,
            'client_secret' => $credentials->clientSecret,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ]);

        try {
            $account = $this->accountGateway->getAccount($domain, $payload['access_token']);
            $storeDomain = $this->refererDomain($referer) ?? $this->baseDomain($account->subdomain);
            $token->storeTokens(
                accountId: (string) $account->accountId,
                subdomain: $storeDomain,
                accessTokenEncrypted: $this->encrypt($payload['access_token']),
                refreshTokenEncrypted: $this->encrypt($payload['refresh_token']),
                tokenMask: $this->mask($payload['access_token']),
                scopes: $payload['scopes'],
                accessExpiresAt: $payload['expires_at'],
                redirectUri: $redirectUri,
            );
            $this->applyScopeState($token, $payload['scopes']);
        } catch (ImboxAmoOAuthException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $token->markInvalid('Не удалось проверить аккаунт amoCRM после OAuth: ' . $exception->getMessage());
            $this->tokens->save($token);

            throw ImboxAmoOAuthException::callbackFailed('Не удалось определить аккаунт amoCRM.');
        }

        $this->tokens->save($token);

        return new AmoOAuthCallbackResult($this->getStatus(), $frontendReturnUrl);
    }

    public function accessToken(): AmoOAuthAccessToken
    {
        $this->oauthCredentialsOrFail();

        $token = $this->tokens->find();
        if ($token === null || !$token->hasAccessToken() || $token->getSubdomain() === null) {
            throw ImboxAmoOAuthException::required('OAuth-токен ещё не сохранён.');
        }

        if ($token->getStatus() === AmoOAuthStatus::Invalid) {
            throw $this->invalidTokenException($token);
        }

        $accessToken = $this->decrypt($token->getAccessTokenEncrypted());
        if ($accessToken === null) {
            $token->markInvalid('Сохранённый access token не удалось расшифровать.');
            $this->tokens->save($token);

            throw ImboxAmoOAuthException::required('Сохранённый access token повреждён.');
        }

        $scopes = $this->resolveActualScopes($token, $accessToken);
        $this->applyScopeState($token, $scopes);
        $scopes = $this->assertScopes($scopes);

        if ($token->isAccessExpired(new DateTimeImmutable(), self::REFRESH_SKEW_SECONDS)) {
            if (!$token->hasRefreshToken()) {
                $token->markInvalid('Access token истёк, refresh token отсутствует.');
                $this->tokens->save($token);

                throw ImboxAmoOAuthException::required('Access token истёк, нужен новый refresh token.');
            }

            $token = $this->refresh($token);
            $accessToken = $this->decrypt($token->getAccessTokenEncrypted());
            if ($accessToken === null) {
                $token->markInvalid('Сохранённый access token не удалось расшифровать.');
                $this->tokens->save($token);

                throw ImboxAmoOAuthException::required('Сохранённый access token повреждён.');
            }

            $scopes = $this->resolveActualScopes($token, $accessToken);
            $this->applyScopeState($token, $scopes);
            $scopes = $this->assertScopes($scopes);
        }

        $subdomain = $token->getSubdomain();
        if ($subdomain === null || trim($subdomain) === '') {
            throw ImboxAmoOAuthException::required('Не сохранён домен аккаунта amoCRM.');
        }

        return new AmoOAuthAccessToken($subdomain, $accessToken, $scopes);
    }

    public function markInvalid(string $error): void
    {
        $token = $this->tokens->find();
        if ($token === null) {
            return;
        }

        $token->markInvalid($error);
        $this->tokens->save($token);
    }

    public function markScopeMissing(string $error): void
    {
        $token = $this->tokens->find();
        if ($token === null) {
            return;
        }

        $scopes = null;
        if ($token->hasAccessToken()) {
            $accessToken = $this->decrypt($token->getAccessTokenEncrypted());
            $actualScopes = $accessToken === null ? null : $this->scopeParser->parse($accessToken);
            if ($actualScopes !== null) {
                $scopes = array_values(array_filter(
                    $actualScopes,
                    static fn(string $scope): bool => $scope !== AmoOAuthConfig::CHAT_HISTORY_SCOPE,
                ));
            }
        }

        $token->markScopeMissing($error, $scopes);
        $this->tokens->save($token);
    }

    public function disconnect(): void
    {
        $token = $this->tokens->find();
        if ($token !== null) {
            $this->tokens->delete($token);
        }
    }

    private function refresh(ImboxAmoOAuthToken $token): ImboxAmoOAuthToken
    {
        $credentials = $this->oauthCredentialsOrFail();
        $refreshToken = $this->decrypt($token->getRefreshTokenEncrypted());
        $domain = $token->getSubdomain();
        if ($refreshToken === null || $domain === null) {
            $token->markInvalid('Refresh token не удалось расшифровать.');
            $this->tokens->save($token);

            throw ImboxAmoOAuthException::required('Refresh token повреждён.');
        }

        $params = [
            'client_id' => $credentials->clientId,
            'client_secret' => $credentials->clientSecret,
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ];
        $redirectUri = $token->getRedirectUri();
        if ($redirectUri !== null && trim($redirectUri) !== '') {
            $params['redirect_uri'] = $redirectUri;
        }

        try {
            $payload = $this->requestToken($domain, $params);
        } catch (ImboxAmoOAuthException $exception) {
            $token->markInvalid('amoCRM отклонил обновление OAuth-токена: ' . $exception->getMessage());
            $this->tokens->save($token);

            throw ImboxAmoOAuthException::required('Не удалось обновить OAuth-токен amoCRM.');
        }

        $token->refreshTokens(
            accessTokenEncrypted: $this->encrypt($payload['access_token']),
            refreshTokenEncrypted: $this->encrypt($payload['refresh_token']),
            tokenMask: $this->mask($payload['access_token']),
            scopes: $payload['scopes'],
            accessExpiresAt: $payload['expires_at'],
        );
        $this->applyScopeState($token, $payload['scopes']);
        $this->tokens->save($token);

        return $token;
    }

    /**
     * @param array<string, string> $params
     * @return array{access_token: string, refresh_token: string, scopes: list<string>|null, expires_at: DateTimeImmutable}
     */
    private function requestToken(string $domain, array $params): array
    {
        $request = $this->requestFactory
            ->createRequest('POST', $this->tokenUrl($domain))
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json');
        $request->getBody()->write(json_encode(
            $params,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));

        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw ImboxAmoOAuthException::unavailable($exception->getMessage());
        }

        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status < 200 || $status >= 300) {
            $detail = $this->errorDetail($body);
            if ($status === 400 || $status === 401 || $status === 403) {
                throw ImboxAmoOAuthException::callbackFailed(
                    'amoCRM отклонил OAuth-запрос (' . $status . ')' . ($detail === '' ? '.' : ': ' . $detail),
                );
            }

            throw ImboxAmoOAuthException::unavailable('HTTP ' . $status . '.');
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw ImboxAmoOAuthException::unavailable('amoCRM вернул некорректный JSON.');
        }

        if (!is_array($decoded)) {
            throw ImboxAmoOAuthException::unavailable('amoCRM вернул пустой ответ.');
        }

        $accessToken = $decoded['access_token'] ?? null;
        $refreshToken = $decoded['refresh_token'] ?? null;
        if (!is_string($accessToken) || trim($accessToken) === ''
            || !is_string($refreshToken) || trim($refreshToken) === ''
        ) {
            throw ImboxAmoOAuthException::unavailable('amoCRM не вернул пару токенов.');
        }

        $expiresIn = is_numeric($decoded['expires_in'] ?? null)
            ? (int) $decoded['expires_in']
            : self::DEFAULT_TOKEN_TTL_SECONDS;
        $serverTime = is_numeric($decoded['server_time'] ?? null)
            ? (int) $decoded['server_time']
            : time();
        $expiresAt = (new DateTimeImmutable())->setTimestamp($serverTime + max(0, $expiresIn));

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            // Фактические права берём из JWT; ответ OAuth — резервный источник.
            // Запрошенные при авторизации scope (config) сюда не подставляем.
            'scopes' => $this->scopeParser->parse($accessToken)
                ?? $this->scopesFromResponse($decoded['scope'] ?? null),
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * @return list<string>|null null — amoCRM не вернул список выданных scope
     */
    private function scopesFromResponse(mixed $scope): ?array
    {
        if (is_string($scope)) {
            $scope = preg_split('/[\s,]+/', trim($scope)) ?: [];
        }
        if (!is_array($scope)) {
            return null;
        }

        $scopes = [];
        foreach ($scope as $item) {
            if (is_string($item) && trim($item) !== '') {
                $scopes[] = trim($item);
            }
        }

        return $scopes === [] ? null : $scopes;
    }

    /**
     * @return list<string>|null
     */
    private function resolveActualScopes(ImboxAmoOAuthToken $token, string $accessToken): ?array
    {
        $scopes = $this->scopeParser->parse($accessToken);
        if ($scopes !== null) {
            return $scopes;
        }

        // JWT без claim `scope` считаем неопределённым: подставлять сюда
        // сохранённые ранее scope нельзя, иначе устаревшая строка снова
        // «подтвердит» external_chat_history.
        if ($this->scopeParser->isJwt($accessToken)) {
            return null;
        }

        // Opaque-токен: используем список из фактического ответа OAuth.
        return $token->hasKnownScopes() ? $token->getScopes() : null;
    }

    /**
     * @param list<string>|null $scopes
     */
    private function applyScopeState(ImboxAmoOAuthToken $token, ?array $scopes): void
    {
        if ($scopes !== null && in_array(AmoOAuthConfig::CHAT_HISTORY_SCOPE, $scopes, true)) {
            if ($token->getScopes() !== $scopes) {
                $token->setActualScopes($scopes);
                $this->tokens->save($token);
            }

            return;
        }

        $error = $scopes === null ? self::SCOPE_UNKNOWN_ERROR : self::SCOPE_MISSING_ERROR;
        if ($token->getScopes() === ($scopes ?? [])
            && $token->getStatus() === AmoOAuthStatus::Invalid
            && $token->getLastError() === $error
        ) {
            return;
        }

        $token->markScopeMissing($error, $scopes);
        $this->tokens->save($token);
    }

    /**
     * @param list<string>|null $scopes
     * @return list<string>
     */
    private function assertScopes(?array $scopes): array
    {
        if ($scopes === null) {
            throw ImboxAmoOAuthException::required(
                'Не удалось определить фактические scope OAuth-токена amoCRM.',
            );
        }

        if (!in_array(AmoOAuthConfig::CHAT_HISTORY_SCOPE, $scopes, true)) {
            throw ImboxAmoOAuthException::scopeMissing();
        }

        return $scopes;
    }

    private function invalidTokenException(ImboxAmoOAuthToken $token): ImboxAmoOAuthException
    {
        $error = $token->getLastError() ?? '';
        if ($error === self::SCOPE_UNKNOWN_ERROR) {
            return ImboxAmoOAuthException::required(
                'Не удалось подтвердить scope внешних чатов в OAuth-токене amoCRM.',
            );
        }

        if ($error === self::SCOPE_MISSING_ERROR
            || $error === self::SCOPE_REJECTED_ERROR
            || str_contains(strtolower($error), 'scope')
        ) {
            return ImboxAmoOAuthException::scopeMissing();
        }

        return ImboxAmoOAuthException::required(
            $error !== '' ? $error : 'OAuth-токен помечен недействительным.',
        );
    }

    private function isStateValid(ImboxAmoOAuthToken $token, string $state): bool
    {
        $state = trim($state);
        $stateHash = $token->getStateHash();
        $expiresAt = $token->getStateExpiresAt();
        if ($state === '' || $stateHash === null || $expiresAt === null) {
            return false;
        }
        if ($expiresAt < new DateTimeImmutable()) {
            return false;
        }

        return hash_equals($stateHash, hash('sha256', $state));
    }

    private function resolveAccountDomain(?string $referer, ImboxAmoOAuthToken $token): string
    {
        $domain = $this->refererDomain($referer);
        if ($domain !== null) {
            return $domain;
        }

        $stored = $token->getSubdomain();
        if ($stored !== null && trim($stored) !== '') {
            return $this->baseDomain($stored);
        }

        // amoCRM обычно передаёт referer; www — безопасный fallback для обмена кода.
        return 'www.amocrm.ru';
    }

    private function refererDomain(?string $referer): ?string
    {
        if ($referer === null) {
            return null;
        }

        $referer = trim($referer);
        if ($referer === '') {
            return null;
        }

        $host = parse_url($referer, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            $host = $referer;
        }

        $host = strtolower(trim($host));
        $host = rtrim($host, '/');
        if (str_contains($host, '/')) {
            $host = substr($host, 0, (int) strpos($host, '/'));
        }
        if ($host === '' || str_contains($host, ' ')) {
            return null;
        }

        return $this->baseDomain($host);
    }

    private function baseDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        if (str_contains($domain, '.amocrm.')) {
            return $domain;
        }

        return $domain . '.amocrm.ru';
    }

    private function tokenUrl(string $domain): string
    {
        return 'https://' . $this->baseDomain($domain) . '/oauth2/access_token';
    }

    private function errorDetail(string $body): string
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $decoded = null;
        }

        if (is_array($decoded)) {
            foreach (['error_description', 'detail', 'title', 'message', 'error'] as $key) {
                $value = $decoded[$key] ?? null;
                if (is_string($value) && trim($value) !== '') {
                    return mb_substr(trim($value), 0, 300);
                }
            }
        }

        return '';
    }

    private function encrypt(string $value): string
    {
        return $this->secretBox->encrypt(['v' => $value]);
    }

    private function decrypt(?string $encrypted): ?string
    {
        if ($encrypted === null || trim($encrypted) === '') {
            return null;
        }

        try {
            $values = $this->secretBox->decrypt($encrypted);
        } catch (Throwable) {
            return null;
        }
        $value = $values['v'] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function mask(string $token): string
    {
        if (strlen($token) <= 16) {
            return '••••';
        }

        return substr($token, 0, 6) . '…' . substr($token, -4);
    }

    private function oauthCredentialsOrFail(): AmoOAuthCredentials
    {
        $credentials = $this->connection->getOAuthCredentials();
        if ($credentials === null) {
            throw ImboxAmoOAuthException::notConfigured($this->missingConfiguration());
        }

        return $credentials;
    }

    /**
     * @return list<string>
     */
    private function missingConfiguration(): array
    {
        $state = $this->connection->getState();
        $missing = [];
        if (!$state->configured) {
            $missing[] = 'Подключение amoCRM (субдомен и долгоживущий токен)';
        }
        if ($state->oauthClientId === null || trim($state->oauthClientId) === '') {
            $missing[] = 'OAuth client ID';
        }
        if (!$state->oauthClientSecretConfigured) {
            $missing[] = 'OAuth client secret';
        }
        if ($missing === []) {
            $missing[] = 'OAuth client credentials (проверьте ключ SecretBox)';
        }

        return $missing;
    }
}
