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

namespace App\Tests\Unit\Crm;

use App\Module\Crm\Application\Service\AmoConnectionService;
use App\Module\Crm\Domain\Entity\AmoCredential;
use App\Module\Crm\Domain\Enum\AmoConnectionStatus;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Repository\AmoCredentialRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoAccountGatewayInterface;
use App\Module\Crm\Domain\ValueObject\AmoAccountInfo;
use App\Shared\Security\SecretBox;
use Codeception\Test\Unit;

use function random_bytes;

final class AmoConnectionServiceTest extends Unit
{
    private const TOKEN = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.test-payload.signature';

    private FakeAmoCredentialRepository $credentials;

    private FakeAmoAccountGateway $gateway;

    private AmoConnectionService $service;

    protected function _before(): void
    {
        $this->credentials = new FakeAmoCredentialRepository();
        $this->gateway = new FakeAmoAccountGateway();
        $this->service = new AmoConnectionService(
            $this->credentials,
            $this->gateway,
            new SecretBox(base64_encode(random_bytes(32))),
        );
    }

    public function testConnectEncryptsTokenAndReturnsMaskedState(): void
    {
        $state = $this->service->connect('mycompany.amocrm.ru', self::TOKEN, 7);

        $this->assertTrue($state->configured);
        $this->assertSame(AmoConnectionStatus::Connected, $state->status);
        $this->assertSame('mycompany', $state->subdomain);
        $this->assertSame(123, $state->accountId);
        $this->assertNotNull($state->tokenMask);
        $this->assertStringNotContainsString(self::TOKEN, $state->tokenMask);
        $this->assertNotNull($this->credentials->credential);
        $this->assertNotSame(self::TOKEN, $this->credentials->credential->getTokenEncrypted());
        $this->assertSame(self::TOKEN, $this->service->getAccessToken());
        $this->assertSame(7, $this->credentials->credential->getCreatedBy());
    }

    public function testConnectReplacesExistingConnection(): void
    {
        $this->service->connect('first', self::TOKEN);
        $secondToken = 'second-' . str_repeat('x', 32);

        $state = $this->service->connect('second', $secondToken);

        $this->assertSame('second', $state->subdomain);
        $this->assertSame($secondToken, $this->service->getAccessToken());
        $this->assertSame(2, $this->credentials->saveCount);
    }

    public function testOAuthCredentialsAreEncryptedAndKeepLongLivedToken(): void
    {
        $this->service->connect('mycompany', self::TOKEN, 7);

        $state = $this->service->saveOAuthCredentials('oauth-client-id', 'oauth-client-secret', 7);

        $this->assertSame('oauth-client-id', $state->oauthClientId);
        $this->assertTrue($state->oauthClientSecretConfigured);
        $credential = $this->credentials->credential;
        $this->assertNotNull($credential);
        $this->assertSame('oauth-client-id', $credential->getOAuthClientId());
        $this->assertNotSame('oauth-client-secret', $credential->getOAuthClientSecretEncrypted());
        $this->assertStringNotContainsString(
            'oauth-client-secret',
            (string) $credential->getOAuthClientSecretEncrypted(),
        );

        $oauth = $this->service->getOAuthCredentials();
        $this->assertNotNull($oauth);
        $this->assertSame('oauth-client-id', $oauth->clientId);
        $this->assertSame('oauth-client-secret', $oauth->clientSecret);
        $this->assertSame(self::TOKEN, $this->service->getAccessToken());
    }

    public function testOAuthClientIdCanBeUpdatedWithoutReenteringSecret(): void
    {
        $this->service->connect('mycompany', self::TOKEN);
        $this->service->saveOAuthCredentials('first-client', 'secret-value');

        $state = $this->service->saveOAuthCredentials('second-client', null);

        $this->assertSame('second-client', $state->oauthClientId);
        $this->assertTrue($state->oauthClientSecretConfigured);
        $this->assertSame('secret-value', $this->service->getOAuthCredentials()?->clientSecret);
    }

    public function testOAuthCredentialsRequireExistingConnection(): void
    {
        $this->expectException(AmoConnectionException::class);

        $this->service->saveOAuthCredentials('oauth-client-id', 'oauth-client-secret');
    }

    public function testTestDoesNotPersistAnything(): void
    {
        $account = $this->service->test('mycompany', self::TOKEN);

        $this->assertSame(123, $account->accountId);
        $this->assertNull($this->credentials->credential);
    }

    public function testSavedConnectionIsMarkedInvalidOn401(): void
    {
        $this->service->connect('mycompany', self::TOKEN);
        $this->gateway->failure = AmoConnectionException::invalidToken();

        try {
            $this->service->testSaved();
            $this->fail('Expected AmoConnectionException.');
        } catch (AmoConnectionException) {
        }

        $credential = $this->credentials->credential;
        $this->assertNotNull($credential);
        $this->assertSame(AmoConnectionStatus::Invalid, $credential->getStatus());
        $this->assertSame(AmoConnectionException::invalidToken()->getMessage(), $credential->getLastError());
    }

    public function testSavedConnectionWithoutCredentialsIsRejected(): void
    {
        $this->expectException(AmoConnectionException::class);

        $this->service->testSaved();
    }

    public function testInvalidSubdomainIsRejected(): void
    {
        $this->expectException(AmoConnectionException::class);

        $this->service->connect('https://bad domain/amocrm.ru', self::TOKEN);
    }

    public function testTooShortTokenIsRejected(): void
    {
        $this->expectException(AmoConnectionException::class);

        $this->service->connect('mycompany', 'short');
    }
}

final class FakeAmoCredentialRepository implements AmoCredentialRepositoryInterface
{
    public ?AmoCredential $credential = null;

    public int $saveCount = 0;

    public function find(): ?AmoCredential
    {
        return $this->credential;
    }

    public function save(AmoCredential $credential): void
    {
        $this->credential = $credential;
        ++$this->saveCount;
    }

    public function delete(AmoCredential $credential): void
    {
        if ($this->credential === $credential) {
            $this->credential = null;
        }
    }
}

final class FakeAmoAccountGateway implements AmoAccountGatewayInterface
{
    public ?AmoConnectionException $failure = null;

    public function getAccount(string $subdomain, string $accessToken): AmoAccountInfo
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return new AmoAccountInfo(123, 'Test account', $subdomain);
    }
}
