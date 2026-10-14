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

namespace App\Module\Bot\Domain\Service;

use App\Module\Bot\Domain\Enum\BotProvider;

/**
 * Настройки ботов мессенджеров.
 *
 * Хранятся в таблице `settings` (ключ → значение), но, в отличие от обычных
 * настроек, управляются отдельным сервисом: ключи зависят от провайдера
 * (`bot.bot_token.telegram`), а токены лежат в зашифрованном виде
 * ({@see \App\Shared\Security\SecretBox}) и в API не отдаются.
 *
 * Ключи:
 * - `bot.provider.enabled.{provider}` — «1»/«0»;
 * - `bot.bot_token.{provider}` — токен бота (зашифрован);
 * - `bot.webhook_secret.{provider}` — секрет подписи webhook'а (зашифрован);
 * - `bot.default_wallet_id` — кошелёк по умолчанию (пусто — первый активный);
 * - `bot.default_direction` — `expense`/`income`;
 * - `bot.allowed_chat_ids` — JSON-массив белого списка чатов (пусто — любые).
 */
interface BotSettingsServiceInterface
{
    public function isEnabled(BotProvider $provider): bool;

    public function setEnabled(BotProvider $provider, bool $enabled): void;

    /** Токен бота; null — не задан. */
    public function getToken(BotProvider $provider): ?string;

    /**
     * Задан ли токен (признак наличия, без расшифровки).
     *
     * Карточке настроек достаточно знать, есть ли значение, — расшифровывать
     * его не нужно. Это принципиально: если мастер-ключ сменился (или значение
     * записано другим ключом), `getToken()` бросает
     * {@see \App\Shared\Security\SecretBoxCorruptedException}, и одна битая
     * строка ломала бы весь `GET /bot/settings`.
     */
    public function hasToken(BotProvider $provider): bool;

    /** Перезаписать токен (шифруется); пустая строка — сброс в null. */
    public function setToken(BotProvider $provider, ?string $token): void;

    /** Секрет подписи webhook'а; null — не задан. */
    public function getWebhookSecret(BotProvider $provider): ?string;

    /** Признак наличия секрета webhook'а (без расшифровки — см. {@see self::hasToken()}). */
    public function hasWebhookSecret(BotProvider $provider): bool;

    /** Сгенерировать и сохранить новый секрет webhook'а. */
    public function generateWebhookSecret(BotProvider $provider): string;

    public function setWebhookSecret(BotProvider $provider, ?string $secret): void;

    /** Кошелёк по умолчанию для операций из сообщений. */
    public function getDefaultWalletId(): ?int;

    public function setDefaultWalletId(?int $walletId): void;

    /** Направление по умолчанию (`expense`/`income`). */
    public function getDefaultDirection(): string;

    public function setDefaultDirection(string $direction): void;

    /** @return list<string> */
    public function getAllowedChatIds(): array;

    /** @param list<string> $chatIds пустой список снимает ограничение */
    public function setAllowedChatIds(array $chatIds): void;

    public function isChatAllowed(string $chatId): bool;
}