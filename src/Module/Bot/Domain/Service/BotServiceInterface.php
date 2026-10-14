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

/**
 * Оркестрация диалога с ботом мессенджера.
 *
 * Обрабатывает входящее сообщение и возвращает ответ: команды `/start`,
 * `/link`, `/unlink`, `/balance`, `/last`, `/help` и свободный текст с суммой.
 */
interface BotServiceInterface
{
    /**
     * Обработать входящее сообщение.
     *
     * Ошибки домена не выходят наружу: бот отвечает подсказкой (вызывающая
     * сторона гарантирует HTTP 200 — мессенджеры повторяют запрос при ошибке).
     *
     * `$updateId` — ключ идемпотентности webhook'а. Мессенджер повторяет вызов,
     * пока не получил быстрый 200, поэтому переданное обновление запоминается
     * **до** обработки: повтор того же `$updateId` отвечает подсказкой и не
     * создаёт дубликат транзакции. `null` отключает дедупликацию (консоль,
     * тесты, прямые вызовы).
     */
    public function handle(
        string $providerCode,
        string $chatId,
        string $externalUserId,
        string $text,
        ?string $updateId = null,
    ): string;
}