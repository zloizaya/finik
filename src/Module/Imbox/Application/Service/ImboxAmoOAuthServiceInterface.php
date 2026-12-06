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

use App\Module\Imbox\Domain\ValueObject\AmoOAuthAccessToken;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthCallbackResult;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthConnectionState;

/**
 * OAuth-подключение Imbox к amoCRM (scope external_chat_history).
 *
 * Долгоживущий токен миграции этим сервисом не используется и не меняется.
 */
interface ImboxAmoOAuthServiceInterface
{
    public function getStatus(): AmoOAuthConnectionState;

    /**
     * Создаёт одноразовый state и возвращает URL авторизации amoCRM.
     *
     * @throws \App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException
     */
    public function authorizeUrl(
        ?int $userId,
        string $redirectUri,
        string $frontendReturnUrl,
    ): string;

    /**
     * Проверяет state, обменивает code на токены и сохраняет подключение.
     * Redirect URI и URL возврата берутся из state, сохранённого при старте.
     *
     * @throws \App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException
     */
    public function handleCallback(
        string $state,
        string $code,
        ?string $referer = null,
        ?string $error = null,
    ): AmoOAuthCallbackResult;

    /**
     * Расшифрованный access token; при истечении автоматически обновляется
     * по refresh token.
     *
     * @throws \App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException
     */
    public function accessToken(): AmoOAuthAccessToken;

    /**
     * Помечает подключение недействительным (например, после 401 от API).
     */
    public function markInvalid(string $error): void;

    /**
     * Помечает scope внешних чатов отсутствующим/отклонённым (403 Invalid scope).
     *
     * Сохраняет фактический список scope без `external_chat_history` и требует
     * повторной авторизации.
     */
    public function markScopeMissing(string $error): void;

    public function disconnect(): void;
}
