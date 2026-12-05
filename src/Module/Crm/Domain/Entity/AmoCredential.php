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

namespace App\Module\Crm\Domain\Entity;

use App\Module\Crm\Domain\Enum\AmoConnectionStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Долгоживущий токен amoCRM для одноразовой миграции.
 *
 * Токен хранится только в зашифрованном виде (`token_encrypted`). В API и
 * логи отдаётся маска. Одна строка = одно подключение; повторное подключение
 * обновляет существующую запись.
 */
#[Entity(table: 'crm_amocrm_credentials')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class AmoCredential
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64, nullable: true)]
    private ?string $accountId = null;

    #[Column(type: 'string', length: 255)]
    private string $subdomain;

    #[Column(type: 'text')]
    private string $tokenEncrypted;

    #[Column(type: 'string', length: 32)]
    private string $tokenMask;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $oauthClientId = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $oauthClientSecretEncrypted = null;

    /** Строкой, а не enum-колонкой: так надёжнее с varchar в Cycle. */
    #[Column(type: 'string', length: 16)]
    private string $status;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $lastCheckedAt = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $lastError = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $createdBy = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $subdomain,
        string $tokenEncrypted,
        string $tokenMask,
        ?int $accountId = null,
        ?int $createdBy = null,
        ?string $oauthClientId = null,
        ?string $oauthClientSecretEncrypted = null,
    ) {
        $subdomain = trim($subdomain);
        if ($subdomain === '') {
            throw new InvalidArgumentException('amoCRM subdomain must not be empty.');
        }
        if ($tokenEncrypted === '') {
            throw new InvalidArgumentException('Encrypted amoCRM token must not be empty.');
        }
        if ($tokenMask === '') {
            throw new InvalidArgumentException('amoCRM token mask must not be empty.');
        }

        $this->subdomain = $subdomain;
        $this->tokenEncrypted = $tokenEncrypted;
        $this->tokenMask = $tokenMask;
        $this->accountId = $accountId === null ? null : (string) $accountId;
        $this->createdBy = $createdBy;
        $this->oauthClientId = $oauthClientId === null ? null : trim($oauthClientId);
        $this->oauthClientSecretEncrypted = $oauthClientSecretEncrypted;
        $this->status = AmoConnectionStatus::Connected->value;
        $this->lastCheckedAt = new DateTimeImmutable();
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

    public function getSubdomain(): string
    {
        return $this->subdomain;
    }

    public function getTokenEncrypted(): string
    {
        return $this->tokenEncrypted;
    }

    public function getTokenMask(): string
    {
        return $this->tokenMask;
    }

    public function getOAuthClientId(): ?string
    {
        return $this->oauthClientId;
    }

    public function getOAuthClientSecretEncrypted(): ?string
    {
        return $this->oauthClientSecretEncrypted;
    }

    public function hasOAuthClientSecret(): bool
    {
        return $this->oauthClientSecretEncrypted !== null
            && trim($this->oauthClientSecretEncrypted) !== '';
    }

    public function getStatus(): AmoConnectionStatus
    {
        return AmoConnectionStatus::from($this->status);
    }

    public function getLastCheckedAt(): ?DateTimeImmutable
    {
        return $this->lastCheckedAt;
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

    public function markConnected(int $accountId, string $subdomain): void
    {
        $this->accountId = (string) $accountId;
        $this->subdomain = $subdomain;
        $this->status = AmoConnectionStatus::Connected->value;
        $this->lastCheckedAt = new DateTimeImmutable();
        $this->lastError = null;
    }

    public function changeToken(string $tokenEncrypted, string $tokenMask): void
    {
        $this->tokenEncrypted = $tokenEncrypted;
        $this->tokenMask = $tokenMask;
    }

    public function changeOAuthClient(string $clientId, ?string $secretEncrypted): void
    {
        $clientId = trim($clientId);
        if ($clientId === '') {
            throw new InvalidArgumentException('amoCRM OAuth client ID must not be empty.');
        }

        $this->oauthClientId = $clientId;
        if ($secretEncrypted !== null) {
            $this->oauthClientSecretEncrypted = $secretEncrypted;
        }
    }

    public function markInvalid(string $error): void
    {
        $this->status = AmoConnectionStatus::Invalid->value;
        $this->lastCheckedAt = new DateTimeImmutable();
        $this->lastError = $error;
    }

    public function disable(): void
    {
        $this->status = AmoConnectionStatus::Disabled->value;
        $this->lastError = null;
    }
}
