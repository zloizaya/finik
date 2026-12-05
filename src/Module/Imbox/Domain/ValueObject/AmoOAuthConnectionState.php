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

namespace App\Module\Imbox\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Безопасное состояние OAuth-подключения Imbox для API.
 *
 * Токены никогда не возвращаются: только маска, scope и срок действия.
 */
final readonly class AmoOAuthConnectionState
{
    /**
     * @param list<string> $missingConfiguration
     * @param list<string> $scopes
     */
    public function __construct(
        public bool $configured,
        public array $missingConfiguration,
        public string $status,
        public ?string $accountId,
        public ?string $subdomain,
        public ?string $tokenMask,
        public array $scopes,
        public bool $hasChatHistoryScope,
        public ?DateTimeImmutable $accessExpiresAt,
        public ?string $lastError,
        public bool $reauthRequired,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'configured' => $this->configured,
            'missingConfiguration' => $this->missingConfiguration,
            'status' => $this->status,
            'accountId' => $this->accountId,
            'subdomain' => $this->subdomain,
            'tokenMask' => $this->tokenMask,
            'scopes' => $this->scopes,
            'hasChatHistoryScope' => $this->hasChatHistoryScope,
            'accessExpiresAt' => $this->accessExpiresAt?->format(DATE_ATOM),
            'lastError' => $this->lastError,
            'reauthRequired' => $this->reauthRequired,
            'reauthUrl' => self::reauthUrl(),
        ];
    }

    public static function reauthUrl(): string
    {
        return '/imbox/amocrm/oauth/start';
    }
}
