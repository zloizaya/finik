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

namespace App\Module\Imbox\Domain\Entity;

use App\Module\Imbox\Domain\Enum\AmoOAuthStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_filter;
use function array_values;
use function implode;
use function in_array;
use function max;
use function preg_split;
use function trim;

/**
 * OAuth-токены amoCRM для Imbox (отдельно от долгоживущего токена миграции).
 *
 * Access/refresh токены хранятся только в зашифрованном виде (`SecretBox`).
 * Одна строка = одно подключение; state одноразовый и хранится хешем.
 */
#[Entity(table: 'imbox_amocrm_oauth_tokens')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class ImboxAmoOAuthToken
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $accountId = null;

    /** Полный домен аккаунта: `company.amocrm.ru` / `company.amocrm.com`. */
    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $subdomain = null;

    /** Redirect URI успешного OAuth: нужен для refresh token. */
    #[Column(type: 'string', length: 2048, nullable: true)]
    private ?string $redirectUri = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $accessTokenEncrypted = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $refreshTokenEncrypted = null;

    #[Column(type: 'string', length: 32, nullable: true)]
    private ?string $tokenMask = null;

    /** Пробелами разделённый список выданных scope. */
    #[Column(type: 'text', nullable: true)]
    private ?string $scopes = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $accessExpiresAt = null;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $stateHash = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $stateExpiresAt = null;

    /** Redirect URI, с которым начат OAuth: должен совпасть при обмене code. */
    #[Column(type: 'string', length: 2048, nullable: true)]
    private ?string $stateRedirectUri = null;

    /** URL frontend, куда вернуть браузер после callback. */
    #[Column(type: 'string', length: 2048, nullable: true)]
    private ?string $stateFrontendUrl = null;

    #[Column(type: 'string', length: 16)]
    private string $status;

    #[Column(type: 'text', nullable: true)]
    private ?string $lastError = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $createdBy = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(?int $createdBy = null)
    {
        $this->createdBy = $createdBy;
        $this->status = AmoOAuthStatus::Disconnected->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccountId(): ?string
    {
        return $this->accountId;
    }

    public function getSubdomain(): ?string
    {
        return $this->subdomain;
    }

    public function getRedirectUri(): ?string
    {
        return $this->redirectUri;
    }

    public function getAccessTokenEncrypted(): ?string
    {
        return $this->accessTokenEncrypted;
    }

    public function getRefreshTokenEncrypted(): ?string
    {
        return $this->refreshTokenEncrypted;
    }

    public function getTokenMask(): ?string
    {
        return $this->tokenMask;
    }

    /**
     * @return list<string>
     */
    public function getScopes(): array
    {
        $raw = trim((string) $this->scopes);
        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[\s,]+/', $raw);
        if ($parts === false) {
            return [];
        }

        return array_values(array_filter($parts, static fn(string $scope): bool => $scope !== ''));
    }

    /**
     * Есть ли сохранённый фактический список scope (в отличие от «неизвестно»).
     */
    public function hasKnownScopes(): bool
    {
        return $this->scopes !== null;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->getScopes(), true);
    }

    public function hasAccessToken(): bool
    {
        return $this->accessTokenEncrypted !== null && trim($this->accessTokenEncrypted) !== '';
    }

    public function hasRefreshToken(): bool
    {
        return $this->refreshTokenEncrypted !== null && trim($this->refreshTokenEncrypted) !== '';
    }

    public function isAccessExpired(DateTimeImmutable $now, int $skewSeconds = 60): bool
    {
        return $this->accessExpiresAt !== null
            && $this->accessExpiresAt <= $now->modify('+' . max(0, $skewSeconds) . ' seconds');
    }

    public function getAccessExpiresAt(): ?DateTimeImmutable
    {
        return $this->accessExpiresAt;
    }

    public function getStateHash(): ?string
    {
        return $this->stateHash;
    }

    public function getStateExpiresAt(): ?DateTimeImmutable
    {
        return $this->stateExpiresAt;
    }

    public function getStateRedirectUri(): ?string
    {
        return $this->stateRedirectUri;
    }

    public function getStateFrontendUrl(): ?string
    {
        return $this->stateFrontendUrl;
    }

    public function getStatus(): AmoOAuthStatus
    {
        return AmoOAuthStatus::from($this->status);
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getCreatedBy(): ?int
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function beginAuthorization(
        string $stateHash,
        DateTimeImmutable $expiresAt,
        string $redirectUri,
        string $frontendUrl,
    ): void {
        $stateHash = trim($stateHash);
        $redirectUri = trim($redirectUri);
        $frontendUrl = trim($frontendUrl);
        if ($stateHash === '') {
            throw new InvalidArgumentException('OAuth state hash must not be empty.');
        }
        if ($redirectUri === '') {
            throw new InvalidArgumentException('OAuth redirect URI must not be empty.');
        }
        if ($frontendUrl === '') {
            throw new InvalidArgumentException('OAuth frontend return URL must not be empty.');
        }

        $this->stateHash = $stateHash;
        $this->stateExpiresAt = $expiresAt;
        $this->stateRedirectUri = $redirectUri;
        $this->stateFrontendUrl = $frontendUrl;
        if (!$this->hasAccessToken()) {
            $this->status = AmoOAuthStatus::Pending->value;
        }
        $this->lastError = null;
    }

    /**
     * @param list<string>|null $scopes null — фактические scope определить не удалось
     */
    public function storeTokens(
        string $accountId,
        string $subdomain,
        string $accessTokenEncrypted,
        string $refreshTokenEncrypted,
        string $tokenMask,
        ?array $scopes,
        DateTimeImmutable $accessExpiresAt,
        ?string $redirectUri = null,
    ): void {
        $this->accountId = $accountId;
        $this->subdomain = $subdomain;
        if ($redirectUri !== null && trim($redirectUri) !== '') {
            $this->redirectUri = trim($redirectUri);
        }
        $this->accessTokenEncrypted = $accessTokenEncrypted;
        $this->refreshTokenEncrypted = $refreshTokenEncrypted;
        $this->tokenMask = $tokenMask;
        $this->scopes = $this->encodeScopes($scopes);
        $this->accessExpiresAt = $accessExpiresAt;
        $this->status = AmoOAuthStatus::Connected->value;
        $this->lastError = null;
        $this->clearAuthorizationState();
    }

    /**
     * @param list<string>|null $scopes null — фактические scope определить не удалось
     */
    public function refreshTokens(
        string $accessTokenEncrypted,
        string $refreshTokenEncrypted,
        string $tokenMask,
        ?array $scopes,
        DateTimeImmutable $accessExpiresAt,
    ): void {
        $this->accessTokenEncrypted = $accessTokenEncrypted;
        $this->refreshTokenEncrypted = $refreshTokenEncrypted;
        $this->tokenMask = $tokenMask;
        $this->scopes = $this->encodeScopes($scopes);
        $this->accessExpiresAt = $accessExpiresAt;
        $this->status = AmoOAuthStatus::Connected->value;
        $this->lastError = null;
    }

    /**
     * Заменяет сохранённые scope фактическими, не меняя статус подключения.
     *
     * @param list<string>|null $scopes
     */
    public function setActualScopes(?array $scopes): void
    {
        $this->scopes = $this->encodeScopes($scopes);
    }

    /**
     * Помечает подключение непригодным: нужного scope нет или его не удалось
     * подтвердить по действующему access-токену.
     *
     * @param list<string>|null $scopes null — список неизвестен
     */
    public function markScopeMissing(string $error, ?array $scopes = null): void
    {
        $this->scopes = $this->encodeScopes($scopes);
        $this->status = AmoOAuthStatus::Invalid->value;
        $this->lastError = $error;
        $this->clearAuthorizationState();
    }

    public function clearAuthorizationState(): void
    {
        $this->stateHash = null;
        $this->stateExpiresAt = null;
        $this->stateRedirectUri = null;
        $this->stateFrontendUrl = null;
    }

    public function markInvalid(string $error): void
    {
        $this->status = AmoOAuthStatus::Invalid->value;
        $this->lastError = $error;
        $this->clearAuthorizationState();
    }

    public function disable(): void
    {
        $this->status = AmoOAuthStatus::Disconnected->value;
        $this->lastError = null;
        $this->clearAuthorizationState();
    }

    /**
     * @param list<string>|null $scopes
     */
    private function encodeScopes(?array $scopes): ?string
    {
        return $scopes === null ? null : implode(' ', $scopes);
    }
}
