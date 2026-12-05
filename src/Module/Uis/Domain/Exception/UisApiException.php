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

namespace App\Module\Uis\Domain\Exception;

use function mb_substr;

class UisApiException extends UisException
{
    public static function authentication(): self
    {
        return new self('UIS отклонил access token.');
    }

    public static function rateLimit(): self
    {
        return new self('UIS временно ограничил частоту запросов.');
    }

    public static function transport(string $message): self
    {
        return new self('Не удалось соединиться с UIS: ' . $message);
    }

    public static function malformedResponse(): self
    {
        return new self('UIS вернул некорректный JSON-RPC ответ.');
    }

    public static function rpcError(int|string|null $code, ?string $message): self
    {
        $suffix = $message === null || $message === '' ? '' : ': ' . mb_substr($message, 0, 300);

        return new self('Ошибка UIS API' . ($code === null ? '' : ' (' . $code . ')') . $suffix);
    }

    public static function forStatus(int $status, ?string $body = null): self
    {
        $suffix = $body === null || $body === '' ? '' : ': ' . mb_substr($body, 0, 300);

        return new self('UIS API вернул HTTP ' . $status . $suffix);
    }
}
