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

namespace App\Module\Bot\Domain\ValueObject;

use App\Module\Bot\Domain\Enum\BotProvider;

/**
 * Нормализованное входящее сообщение мессенджера.
 *
 * Провайдеры приводят свои payload'ы (Telegram Update, MAX-событие) к этой
 * структуре; вся дальнейшая логика бота работает только с ней.
 */
final readonly class IncomingMessage
{
    /**
     * @param string $chatId куда отправлять ответ (Telegram chat_id / MAX chat_id)
     * @param string $externalUserId идентификатор пользователя в мессенджере
     * @param string $text текст сообщения (команда или свободный текст)
     * @param string|null $updateId ключ идемпотентности webhook'а (повторный update игнорируется)
     * @param array<string, mixed> $rawPayload исходное тело запроса (для логов и отладки)
     */
    public function __construct(
        public BotProvider $provider,
        public string $chatId,
        public string $externalUserId,
        public string $text,
        public ?string $updateId = null,
        public array $rawPayload = [],
    ) {
    }
}