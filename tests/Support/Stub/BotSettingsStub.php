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

namespace App\Tests\Support\Stub;

use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;

/**
 * Стаб настроек ботов для unit-тестов парсеров update'ов.
 *
 * Значения задаются напрямую в конструкторе: unit-тесты проверяют разбор
 * payload'а, а не работу с `settings`.
 */
final class BotSettingsStub implements BotSettingsServiceInterface
{
    /**
     * @param array<string, string> $tokens токены по коду провайдера
     * @param array<string, string> $secrets секреты webhook'а по коду провайдера
     * @param array<string, bool> $enabled включённые провайдеры
     * @param list<string> $allowedChatIds белый список чатов (пусто — любые)
     */
    public function __construct(
        private readonly array $tokens = [],
        private readonly array $secrets = [],
        private readonly array $enabled = [],
        private readonly int $defaultWalletId = 0,
        private readonly string $defaultDirection = 'expense',
        private readonly array $allowedChatIds = [],
    ) {
    }

    public function isEnabled(BotProvider $provider): bool
    {
        return $this->enabled[$provider->value] ?? false;
    }

    public function setEnabled(BotProvider $provider, bool $enabled): void
    {
        // Стаб только для чтения.
    }

    public function getToken(BotProvider $provider): ?string
    {
        return $this->tokens[$provider->value] ?? null;
    }

    public function hasToken(BotProvider $provider): bool
    {
        return $this->getToken($provider) !== null;
    }

    public function setToken(BotProvider $provider, ?string $token): void
    {
    }

    public function getWebhookSecret(BotProvider $provider): ?string
    {
        return $this->secrets[$provider->value] ?? null;
    }

    public function hasWebhookSecret(BotProvider $provider): bool
    {
        return $this->getWebhookSecret($provider) !== null;
    }

    public function generateWebhookSecret(BotProvider $provider): string
    {
        return 'stub-secret';
    }

    public function setWebhookSecret(BotProvider $provider, ?string $secret): void
    {
    }

    public function getDefaultWalletId(): ?int
    {
        return $this->defaultWalletId === 0 ? null : $this->defaultWalletId;
    }

    public function setDefaultWalletId(?int $walletId): void
    {
    }

    public function getDefaultDirection(): string
    {
        return $this->defaultDirection;
    }

    public function setDefaultDirection(string $direction): void
    {
    }

    public function getAllowedChatIds(): array
    {
        return $this->allowedChatIds;
    }

    public function setAllowedChatIds(array $chatIds): void
    {
    }

    public function isChatAllowed(string $chatId): bool
    {
        return $this->allowedChatIds === [] || in_array(trim($chatId), $this->allowedChatIds, true);
    }
}