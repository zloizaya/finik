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

namespace App\Module\Crm\Domain\ValueObject;

use App\Module\Crm\Domain\Enum\AmoConnectionStatus;
use App\Module\Crm\Domain\Entity\AmoCredential;
use DateTimeImmutable;

/**
 * Безопасное состояние подключения для API: токен никогда не возвращается.
 */
final readonly class AmoConnectionState
{
    public function __construct(
        public bool $configured,
        public AmoConnectionStatus $status,
        public ?int $accountId,
        public ?string $subdomain,
        public ?string $tokenMask,
        public ?DateTimeImmutable $lastCheckedAt,
        public ?string $lastError,
        public ?string $oauthClientId = null,
        public bool $oauthClientSecretConfigured = false,
    ) {
    }

    public static function disconnected(): self
    {
        return new self(
            configured: false,
            status: AmoConnectionStatus::Disabled,
            accountId: null,
            subdomain: null,
            tokenMask: null,
            lastCheckedAt: null,
            lastError: null,
        );
    }

    public static function fromCredential(AmoCredential $credential): self
    {
        return new self(
            configured: true,
            status: $credential->getStatus(),
            accountId: $credential->getAccountId() === null ? null : (int) $credential->getAccountId(),
            subdomain: $credential->getSubdomain(),
            tokenMask: $credential->getTokenMask(),
            lastCheckedAt: $credential->getLastCheckedAt(),
            lastError: $credential->getLastError(),
            oauthClientId: $credential->getOAuthClientId(),
            oauthClientSecretConfigured: $credential->hasOAuthClientSecret(),
        );
    }
}
