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

namespace App\Module\Crm\Application\Service;

use App\Module\Crm\Domain\Entity\AmoCredential;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Repository\AmoCredentialRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoAccountGatewayInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\ValueObject\AmoAccountInfo;
use App\Module\Crm\Domain\ValueObject\AmoConnectionState;
use App\Module\Crm\Domain\ValueObject\AmoOAuthCredentials;
use App\Shared\Security\SecretBox;
use Throwable;

use function is_string;
use function preg_match;
use function str_contains;
use function str_ends_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

/**
 * Подключение к amoCRM: долгоживущий токен миграции и OAuth-приложение Imbox.
 *
 * Долгоживущий токен проверяется read-only запросом и сохраняется в
 * зашифрованном виде. OAuth client_secret Imbox тоже шифруется SecretBox;
 * в API возвращаются только маска токена и признак настроенного секрета.
 */
final readonly class AmoConnectionService implements AmoConnectionServiceInterface
{
    private const SUBDOMAIN_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    public function __construct(
        private AmoCredentialRepositoryInterface $credentials,
        private AmoAccountGatewayInterface $gateway,
        private SecretBox $secretBox,
    ) {
    }

    public function getState(): AmoConnectionState
    {
        $credential = $this->credentials->find();

        return $credential === null
            ? AmoConnectionState::disconnected()
            : AmoConnectionState::fromCredential($credential);
    }

    public function connect(string $subdomain, string $token, ?int $userId = null): AmoConnectionState
    {
        $subdomain = $this->normalizeSubdomain($subdomain);
        $token = $this->normalizeToken($token);
        $account = $this->gateway->getAccount($subdomain, $token);

        $credential = $this->credentials->find();
        if ($credential === null) {
            $credential = new AmoCredential(
                subdomain: $subdomain,
                tokenEncrypted: $this->encryptToken($token),
                tokenMask: $this->maskToken($token),
                accountId: $account->accountId,
                createdBy: $userId,
            );
        } else {
            $credential->changeToken($this->encryptToken($token), $this->maskToken($token));
            $credential->markConnected($account->accountId, $subdomain);
        }

        $this->credentials->save($credential);

        return AmoConnectionState::fromCredential($credential);
    }

    public function test(string $subdomain, string $token): AmoAccountInfo
    {
        return $this->gateway->getAccount(
            $this->normalizeSubdomain($subdomain),
            $this->normalizeToken($token),
        );
    }

    public function testSaved(): AmoAccountInfo
    {
        $credential = $this->credentials->find();
        if ($credential === null) {
            throw AmoConnectionException::notConfigured();
        }

        try {
            $token = $this->getAccessToken();
        } catch (Throwable) {
            $token = null;
        }

        if ($token === null) {
            $credential->markInvalid('Сохранённый токен не удалось расшифровать.');
            $this->credentials->save($credential);

            throw AmoConnectionException::invalidToken();
        }

        try {
            $account = $this->gateway->getAccount($credential->getSubdomain(), $token);
        } catch (AmoConnectionException $exception) {
            $credential->markInvalid($exception->getMessage());
            $this->credentials->save($credential);

            throw $exception;
        }

        $credential->markConnected($account->accountId, $credential->getSubdomain());
        $this->credentials->save($credential);

        return $account;
    }

    public function disconnect(): void
    {
        $credential = $this->credentials->find();
        if ($credential !== null) {
            $this->credentials->delete($credential);
        }
    }

    public function saveOAuthCredentials(
        string $clientId,
        ?string $clientSecret,
        ?int $userId = null,
    ): AmoConnectionState {
        $credential = $this->credentials->find();
        if ($credential === null) {
            throw AmoConnectionException::oauthRequiresConnection();
        }

        $clientId = trim($clientId);
        if ($clientId === '' || strlen($clientId) > 255) {
            throw AmoConnectionException::invalidOAuthClientId();
        }

        $clientSecret = $clientSecret === null ? null : trim($clientSecret);
        if ($clientSecret === '') {
            $clientSecret = null;
        }
        if ($clientSecret === null && !$credential->hasOAuthClientSecret()) {
            throw AmoConnectionException::oauthClientSecretRequired();
        }
        if ($clientSecret !== null && strlen($clientSecret) > 8192) {
            throw AmoConnectionException::invalidOAuthClientSecret();
        }

        $credential->changeOAuthClient(
            $clientId,
            $clientSecret === null ? null : $this->encryptToken($clientSecret),
        );
        $this->credentials->save($credential);

        return AmoConnectionState::fromCredential($credential);
    }

    public function getOAuthCredentials(): ?AmoOAuthCredentials
    {
        $credential = $this->credentials->find();
        if ($credential === null) {
            return null;
        }

        $clientId = $credential->getOAuthClientId();
        if ($clientId === null || trim($clientId) === '' || !$credential->hasOAuthClientSecret()) {
            return null;
        }

        $encrypted = $credential->getOAuthClientSecretEncrypted();
        if ($encrypted === null) {
            return null;
        }

        try {
            $values = $this->secretBox->decrypt($encrypted);
        } catch (Throwable) {
            return null;
        }

        $secret = $values['v'] ?? null;
        if (!is_string($secret) || trim($secret) === '') {
            return null;
        }

        return new AmoOAuthCredentials($clientId, $secret);
    }

    public function getAccessToken(): ?string
    {
        $credential = $this->credentials->find();
        if ($credential === null) {
            return null;
        }

        $values = $this->secretBox->decrypt($credential->getTokenEncrypted());
        $token = $values['v'] ?? null;

        return is_string($token) && trim($token) !== '' ? $token : null;
    }

    private function normalizeSubdomain(string $subdomain): string
    {
        $subdomain = strtolower(trim($subdomain));

        if (str_contains($subdomain, '://')) {
            $host = parse_url($subdomain, PHP_URL_HOST);
            $subdomain = is_string($host) ? $host : $subdomain;
        }

        $suffixes = ['.amocrm.ru', '.amocrm.com'];
        foreach ($suffixes as $suffix) {
            if (str_ends_with($subdomain, $suffix)) {
                $subdomain = substr($subdomain, 0, -strlen($suffix));
            }
        }

        if ($subdomain === '' || preg_match(self::SUBDOMAIN_PATTERN, $subdomain) !== 1) {
            throw AmoConnectionException::invalidSubdomain($subdomain);
        }

        return $subdomain;
    }

    private function normalizeToken(string $token): string
    {
        $token = trim($token);
        if ($token === '' || strlen($token) < 20) {
            throw AmoConnectionException::invalidToken();
        }

        return $token;
    }

    private function encryptToken(string $token): string
    {
        return $this->secretBox->encrypt(['v' => $token]);
    }

    private function maskToken(string $token): string
    {
        if (strlen($token) <= 16) {
            return '••••';
        }

        return substr($token, 0, 6) . '…' . substr($token, -4);
    }
}
