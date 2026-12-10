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

namespace App\Tests\Unit\Imbox;

use App\Module\Crm\Domain\Service\AmoAccountGatewayInterface;
use App\Module\Crm\Domain\ValueObject\AmoAccountInfo;
use App\Module\Crm\Domain\ValueObject\AmoOAuthCredentials;
use App\Module\Imbox\Application\Service\ImboxAmoOAuthService;
use App\Module\Imbox\Domain\Entity\ImboxAmoOAuthToken;
use App\Module\Imbox\Domain\Enum\AmoOAuthStatus;
use App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException;
use App\Module\Imbox\Domain\Repository\ImboxAmoOAuthTokenRepositoryInterface;
use App\Module\Imbox\Domain\Service\AmoAccessTokenScopeParser;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthConfig;
use App\Shared\Security\SecretBox;
use App\Tests\Support\Helper\FakeAmoConnectionServiceForOAuth;
use ArrayObject;
use Codeception\Test\Unit;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

use function array_shift;
use function base64_encode;
use function json_decode;
use function json_encode;
use function parse_str;
use function parse_url;
use function random_bytes;
use function rtrim;
use function strtr;

final class ImboxAmoOAuthServiceTest extends Unit
{
    private const ACCESS_TOKEN = 'access-token-value-1234567890';

    private const REFRESH_TOKEN = 'refresh-token-value-1234567890';

    private FakeImboxAmoOAuthTokenRepository $tokens;

    /** @var ArrayObject<int, RequestInterface> */
    private ArrayObject $requests;

    private SecretBox $secretBox;

    protected function _before(): void
    {
        $this->tokens = new FakeImboxAmoOAuthTokenRepository();
        $this->requests = new ArrayObject();
        $this->secretBox = new SecretBox(base64_encode(random_bytes(32)));
    }

    public function testAuthorizationUrlContainsExternalChatHistoryScopeAndState(): void
    {
        $service = $this->service([]);

        $url = $service->authorizeUrl(
            7,
            'https://finik.test/imbox/amocrm/oauth/callback',
            'https://finik.test/#/imbox?amocrm=connected',
        );

        $this->assertStringStartsWith(AmoOAuthConfig::AUTHORIZE_URL . '?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('client-id', $query['client_id'] ?? null);
        $this->assertStringContainsString('external_chat_history', (string) ($query['scope'] ?? ''));
        $this->assertStringContainsString('crm', (string) ($query['scope'] ?? ''));
        $this->assertSame(
            'https://finik.test/imbox/amocrm/oauth/callback',
            $query['redirect_uri'] ?? null,
        );

        $state = (string) ($query['state'] ?? '');
        $this->assertNotSame('', $state);
        $token = $this->tokens->token;
        $this->assertNotNull($token);
        $this->assertSame(hash('sha256', $state), $token->getStateHash());
        $this->assertSame(
            'https://finik.test/imbox/amocrm/oauth/callback',
            $token->getStateRedirectUri(),
        );
        $this->assertSame(
            'https://finik.test/#/imbox?amocrm=connected',
            $token->getStateFrontendUrl(),
        );
        $this->assertSame(AmoOAuthStatus::Pending, $token->getStatus());
        $this->assertSame(7, $token->getCreatedBy());
    }

    public function testCallbackStoresEncryptedTokensAndGrantedScopes(): void
    {
        $service = $this->service([
            [200, $this->tokenPayload(scope: 'crm files notifications external_chat_history')],
        ]);

        $state = $this->start($service, 1);
        $result = $service->handleCallback($state, 'authorization-code', 'https://company.amocrm.ru');
        $connection = $result->connection;

        $this->assertSame(
            'https://finik.test/#/imbox?amocrm=connected',
            $result->frontendReturnUrl,
        );
        $this->assertTrue($connection->configured);
        $this->assertSame('connected', $connection->status);
        $this->assertSame('42', $connection->accountId);
        $this->assertTrue($connection->hasChatHistoryScope);
        $this->assertFalse($connection->reauthRequired);
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, (string) $connection->tokenMask);

        $token = $this->tokens->token;
        $this->assertNotNull($token);
        $this->assertNotSame(self::ACCESS_TOKEN, $token->getAccessTokenEncrypted());
        $this->assertNotSame(self::REFRESH_TOKEN, $token->getRefreshTokenEncrypted());
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, (string) $token->getAccessTokenEncrypted());
        $this->assertSame(self::ACCESS_TOKEN, $service->accessToken()->accessToken);
        $this->assertSame('company.amocrm.ru', $service->accessToken()->subdomain);

        $request = $this->requests[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(
            'https://company.amocrm.ru/oauth2/access_token',
            (string) $request->getUri(),
        );
        $body = $this->decodedBody($request);
        $this->assertSame('authorization_code', $body['grant_type']);
        $this->assertSame('authorization-code', $body['code']);
        $this->assertSame('client-secret', $body['client_secret']);
        $this->assertSame(
            'https://finik.test/imbox/amocrm/oauth/callback',
            $body['redirect_uri'],
        );
    }

    public function testExpiredAccessTokenIsRefreshedAutomatically(): void
    {
        $service = $this->service([
            [200, $this->tokenPayload(expiresIn: 0)],
            [200, $this->tokenPayload(
                accessToken: 'new-access-token-1234567890',
                refreshToken: 'new-refresh-token-1234567890',
            )],
        ]);

        $state = $this->start($service);
        $service->handleCallback($state, 'authorization-code', 'https://company.amocrm.ru');
        $access = $service->accessToken();

        $this->assertSame('new-access-token-1234567890', $access->accessToken);
        $this->assertCount(2, $this->requests);
        $refreshRequest = $this->requests[1];
        $body = $this->decodedBody($refreshRequest);
        $this->assertSame('refresh_token', $body['grant_type']);
        $this->assertSame(self::REFRESH_TOKEN, $body['refresh_token']);
        $token = $this->tokens->token;
        $this->assertNotNull($token);
        $this->assertNotSame(self::REFRESH_TOKEN, $token->getRefreshTokenEncrypted());
    }

    public function testRejectedRefreshMarksConnectionInvalidAndRequestsReauth(): void
    {
        $service = $this->service([
            [200, $this->tokenPayload(expiresIn: 0)],
            [401, '{"error":"invalid_grant","error_description":"refresh token expired"}'],
        ]);

        $state = $this->start($service);
        $service->handleCallback($state, 'authorization-code', 'https://company.amocrm.ru');

        try {
            $service->accessToken();
            $this->fail('Expected ImboxAmoOAuthException.');
        } catch (ImboxAmoOAuthException $exception) {
            $this->assertSame(403, $exception->getHttpStatusCode());
            $this->assertSame('amocrm_oauth_required', $exception->getErrorData()['code'] ?? null);
            $this->assertSame('/imbox/amocrm/oauth/start', $exception->getErrorData()['reauthUrl'] ?? null);
        }

        $token = $this->tokens->token;
        $this->assertNotNull($token);
        $this->assertSame(AmoOAuthStatus::Invalid, $token->getStatus());
    }

    public function testCorruptedStoredTokenRequestsReauth(): void
    {
        $token = new ImboxAmoOAuthToken();
        $token->storeTokens(
            accountId: '42',
            subdomain: 'company.amocrm.ru',
            accessTokenEncrypted: 'corrupted-ciphertext',
            refreshTokenEncrypted: 'corrupted-refresh',
            tokenMask: '***',
            scopes: ['external_chat_history'],
            accessExpiresAt: new \DateTimeImmutable('+1 day'),
        );
        $this->tokens->token = $token;

        $service = $this->service([]);

        try {
            $service->accessToken();
            $this->fail('Expected ImboxAmoOAuthException.');
        } catch (ImboxAmoOAuthException $exception) {
            $this->assertSame('amocrm_oauth_required', $exception->getErrorData()['code'] ?? null);
        }

        $this->assertSame(AmoOAuthStatus::Invalid, $token->getStatus());
    }

    public function testTokenWithoutChatHistoryScopeRequestsReauth(): void
    {
        $service = $this->service([
            [200, $this->tokenPayload(scope: 'crm files')],
        ]);

        $state = $this->start($service);
        $service->handleCallback($state, 'authorization-code', 'https://company.amocrm.ru');

        try {
            $service->accessToken();
            $this->fail('Expected ImboxAmoOAuthException.');
        } catch (ImboxAmoOAuthException $exception) {
            $this->assertSame('amocrm_scope_missing', $exception->getErrorData()['code'] ?? null);
            $this->assertSame('external_chat_history', $exception->getErrorData()['scope'] ?? null);
        }
    }

    public function testCallbackUsesJwtScopesWhenResponseScopeIsMissing(): void
    {
        $accessToken = $this->jwt(['scope' => 'external_chat_history crm files']);
        $service = $this->service([
            [200, $this->tokenPayload(accessToken: $accessToken, scope: null)],
        ]);

        $state = $this->start($service);
        $result = $service->handleCallback($state, 'authorization-code', 'https://company.amocrm.ru');

        $this->assertSame('connected', $result->connection->status);
        $this->assertTrue($result->connection->hasChatHistoryScope);
        $this->assertFalse($result->connection->reauthRequired);
        $this->assertSame(
            ['external_chat_history', 'crm', 'files'],
            $result->connection->scopes,
        );
        $this->assertSame(
            ['external_chat_history', 'crm', 'files'],
            $service->accessToken()->scopes,
        );
    }

    public function testStatusUsesJwtScopesInsteadOfStaleDatabaseScopes(): void
    {
        $accessToken = $this->jwt([
            'scope' => 'push_notifications files crm files_delete notifications',
        ]);
        $token = $this->storedToken($accessToken, [
            'external_chat_history',
            'crm',
            'files',
            'notifications',
        ]);
        $this->tokens->token = $token;

        $status = $this->service([])->getStatus();

        $this->assertFalse($status->hasChatHistoryScope);
        $this->assertTrue($status->reauthRequired);
        $this->assertSame('invalid', $status->status);
        $this->assertSame(
            ['push_notifications', 'files', 'crm', 'files_delete', 'notifications'],
            $status->scopes,
        );
        $this->assertSame(
            ['push_notifications', 'files', 'crm', 'files_delete', 'notifications'],
            $token->getScopes(),
        );
        $this->assertSame(AmoOAuthStatus::Invalid, $token->getStatus());
        $this->assertNotNull($token->getLastError());
    }

    public function testStatusReadsScopesArrayClaimFromJwt(): void
    {
        $accessToken = $this->jwt([
            'scopes' => ['push_notifications', 'files', 'crm', 'files_delete', 'notifications'],
        ]);
        $token = $this->storedToken($accessToken, [
            'external_chat_history',
            'crm',
            'files',
        ]);
        $this->tokens->token = $token;

        $status = $this->service([])->getStatus();

        $this->assertFalse($status->hasChatHistoryScope);
        $this->assertTrue($status->reauthRequired);
        $this->assertSame('invalid', $status->status);
        $this->assertSame(
            ['push_notifications', 'files', 'crm', 'files_delete', 'notifications'],
            $status->scopes,
        );
        $this->assertSame(
            ['push_notifications', 'files', 'crm', 'files_delete', 'notifications'],
            $token->getScopes(),
        );
        $this->assertSame(AmoOAuthStatus::Invalid, $token->getStatus());
        $this->assertNotNull($token->getLastError());
    }

    public function testStatusRequiresReauthWhenJwtHasNoScopeClaim(): void
    {
        $token = $this->storedToken($this->jwt(['sub' => '42']), [
            'external_chat_history',
            'crm',
        ]);
        $this->tokens->token = $token;

        $status = $this->service([])->getStatus();

        $this->assertFalse($status->hasChatHistoryScope);
        $this->assertTrue($status->reauthRequired);
        $this->assertSame([], $status->scopes);
        $this->assertSame([], $token->getScopes());
        $this->assertSame(AmoOAuthStatus::Invalid, $token->getStatus());
        $this->assertNotNull($token->getLastError());
    }

    public function testMarkScopeMissingPersistsInvalidStatusAndDropsChatScope(): void
    {
        $accessToken = $this->jwt([
            'scope' => 'external_chat_history push_notifications files crm notifications',
        ]);
        $token = $this->storedToken($accessToken, [
            'external_chat_history',
            'push_notifications',
            'files',
            'crm',
            'notifications',
        ]);
        $this->tokens->token = $token;

        $service = $this->service([]);
        $service->markScopeMissing('amoCRM отклонил OAuth scope (403 Invalid scope).');

        $this->assertSame(AmoOAuthStatus::Invalid, $token->getStatus());
        $this->assertSame('amoCRM отклонил OAuth scope (403 Invalid scope).', $token->getLastError());
        $this->assertNotContains('external_chat_history', $token->getScopes());

        $status = $service->getStatus();
        $this->assertFalse($status->hasChatHistoryScope);
        $this->assertTrue($status->reauthRequired);
        $this->assertSame('invalid', $status->status);
        $this->assertSame('amoCRM отклонил OAuth scope (403 Invalid scope).', $status->lastError);
    }

    public function testInvalidStateIsRejectedWithoutHttpCall(): void
    {
        $service = $this->service([]);

        try {
            $service->handleCallback('forged-state', 'authorization-code');
            $this->fail('Expected ImboxAmoOAuthException.');
        } catch (ImboxAmoOAuthException $exception) {
            $this->assertSame('amocrm_oauth_invalid_state', $exception->getErrorData()['code'] ?? null);
        }

        $this->assertCount(0, $this->requests);
    }

    public function testNotConfiguredErrorListsMissingConnectionSettings(): void
    {
        $service = $this->service([], withOAuthCredentials: false);

        try {
            $service->authorizeUrl(
                1,
                'https://finik.test/imbox/amocrm/oauth/callback',
                'https://finik.test/#/imbox?amocrm=connected',
            );
            $this->fail('Expected ImboxAmoOAuthException.');
        } catch (ImboxAmoOAuthException $exception) {
            $this->assertSame(422, $exception->getHttpStatusCode());
            $this->assertSame('amocrm_oauth_not_configured', $exception->getErrorData()['code'] ?? null);
            $missing = $exception->getErrorData()['missing'] ?? [];
            $this->assertIsArray($missing);
            $this->assertContains('OAuth client ID', $missing);
            $this->assertContains('OAuth client secret', $missing);
        }
    }

    /**
     * @param list<array{0:int,1:string}> $responses
     */
    private function service(array $responses, bool $withOAuthCredentials = true): ImboxAmoOAuthService
    {
        $connection = new FakeAmoConnectionServiceForOAuth();
        $connection->oauthCredentials = $withOAuthCredentials
            ? new AmoOAuthCredentials('client-id', 'client-secret')
            : null;

        return new ImboxAmoOAuthService(
            $this->tokens,
            $connection,
            new AmoOAuthConfig(),
            $this->secretBox,
            $this->http($responses),
            new HttpFactory(),
            new FakeAmoAccountGatewayForOAuth(),
            new AmoAccessTokenScopeParser(),
        );
    }

    /**
     * @param list<string> $scopes
     */
    private function storedToken(string $accessToken, array $scopes): ImboxAmoOAuthToken
    {
        $token = new ImboxAmoOAuthToken();
        $token->storeTokens(
            accountId: '42',
            subdomain: 'company.amocrm.ru',
            accessTokenEncrypted: $this->secretBox->encrypt(['v' => $accessToken]),
            refreshTokenEncrypted: $this->secretBox->encrypt(['v' => self::REFRESH_TOKEN]),
            tokenMask: '***',
            scopes: $scopes,
            accessExpiresAt: new \DateTimeImmutable('+1 day'),
        );

        return $token;
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function jwt(array $claims): string
    {
        return $this->base64Url('{"alg":"none","typ":"JWT"}')
            . '.' . $this->base64Url((string) json_encode($claims))
            . '.signature';
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function start(ImboxAmoOAuthService $service, ?int $userId = null): string
    {
        return $this->stateFromUrl($service->authorizeUrl(
            $userId,
            'https://finik.test/imbox/amocrm/oauth/callback',
            'https://finik.test/#/imbox?amocrm=connected',
        ));
    }

    /**
     * @param list<array{0:int,1:string}> $responses
     */
    private function http(array $responses): ClientInterface
    {
        $requests = $this->requests;
        $queue = $responses;

        return new class ($queue, $requests) implements ClientInterface {
            /**
             * @param list<array{0:int,1:string}> $queue
             * @param ArrayObject<int, RequestInterface> $requests
             */
            public function __construct(
                private array $queue,
                private ArrayObject $requests,
            ) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests->append($request);
                $next = array_shift($this->queue);
                if ($next === null) {
                    throw new RuntimeException('No HTTP response prepared.');
                }

                return new Response($next[0], [], $next[1]);
            }
        };
    }

    private function tokenPayload(
        string $accessToken = self::ACCESS_TOKEN,
        string $refreshToken = self::REFRESH_TOKEN,
        int $expiresIn = 86400,
        ?string $scope = 'crm files notifications external_chat_history',
    ): string {
        $payload = [
            'token_type' => 'Bearer',
            'expires_in' => $expiresIn,
            'server_time' => time(),
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
        ];
        if ($scope !== null) {
            $payload['scope'] = $scope;
        }

        return (string) json_encode($payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodedBody(RequestInterface $request): array
    {
        $decoded = json_decode((string) $request->getBody(), true);
        $this->assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function stateFromUrl(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? null;
        $this->assertIsString($state);

        return $state;
    }
}

final class FakeImboxAmoOAuthTokenRepository implements ImboxAmoOAuthTokenRepositoryInterface
{
    public ?ImboxAmoOAuthToken $token = null;

    public function find(): ?ImboxAmoOAuthToken
    {
        return $this->token;
    }

    public function save(ImboxAmoOAuthToken $token): void
    {
        $this->token = $token;
    }

    public function delete(ImboxAmoOAuthToken $token): void
    {
        if ($this->token === $token) {
            $this->token = null;
        }
    }
}

final class FakeAmoAccountGatewayForOAuth implements AmoAccountGatewayInterface
{
    public function getAccount(string $subdomain, string $accessToken): AmoAccountInfo
    {
        return new AmoAccountInfo(42, 'Test account', 'company');
    }
}
