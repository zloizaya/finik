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

use App\Module\Bot\Domain\ValueObject\BotReply;
use App\Module\Bot\Domain\ValueObject\IncomingMessage;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Контракт мессенджера-бота.
 *
 * Общая логика (парсинг текста, привязка пользователя, создание операций)
 * живёт в домене модуля Bot и одинакова для всех мессенджеров; реализации
 * отличаются только транспортом (Telegram Bot API vs MAX Bot API).
 */
interface BotProviderInterface
{
    /** Код провайдера (`telegram`/`max`), совпадает со сегментом {provider} в URL webhook'а. */
    public function getCode(): string;

    public function getDisplayName(): string;

    /**
     * Проверка секрета из URL и заголовка мессенджера.
     *
     * Секрет приходит двумя путями: сегментом пути (`{secret}`) — так его
     * видит мессенджер при перенастройке webhook'а, и заголовком
     * {@see \App\Module\Bot\Domain\Enum\BotProvider::secretHeader()} — так
     * Telegram подписывает каждый вызов. Достаточно совпадения любого из них.
     */
    public function verifySecret(ServerRequestInterface $request, string $urlSecret): bool;

    /**
     * Приведение payload'а мессенджера к общему {@see IncomingMessage}.
     *
     * @param array<string, mixed> $payload разобранное тело запроса
     *
     * @return IncomingMessage|null null — если payload не содержит сообщения
     *         (подписка, реакция, служебное событие): отвечать не нужно
     */
    public function parseUpdate(array $payload): ?IncomingMessage;

    /** Отправка ответа пользователю. */
    public function sendReply(string $chatId, BotReply $reply): void;

    /** Регистрация webhook'а у мессенджера (консоль `bot:webhook:setup`). */
    public function setWebhook(string $webhookUrl, string $secret): void;

    /** Снятие webhook'а у мессенджера (консоль `bot:webhook:delete`). */
    public function deleteWebhook(): void;

    /** Инструкция для UI: как сотруднику привязать аккаунт. */
    public function getLinkInstructions(): string;
}