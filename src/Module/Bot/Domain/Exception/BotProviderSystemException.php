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

namespace App\Module\Bot\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Системная ошибка API мессенджера: неверный токен, превышен лимит запросов,
 * недоступность сервиса, неожиданный формат ответа.
 *
 * Не путать с ошибкой разбора сообщения: системный сбой повторился бы на
 * каждом webhook'е, поэтому он логируется и не приводит к зацикливанию.
 *
 * Секретов и токенов в сообщении нет — только код провайдера и HTTP-статус.
 */
#[UserException]
final class BotProviderSystemException extends RuntimeException
{
    public static function invalidToken(string $provider): self
    {
        return new self(sprintf('Мессенджер %s отклонил токен бота.', $provider));
    }

    public static function rateLimit(string $provider): self
    {
        return new self(sprintf('Мессенджер %s ограничил частоту запросов.', $provider));
    }

    public static function api(string $provider, int $statusCode): self
    {
        return new self(sprintf('API мессенджера %s вернул HTTP %d.', $provider, $statusCode), $statusCode);
    }

    public static function malformed(string $provider, string $url = ''): self
    {
        return new self(
            sprintf('Мессенджер %s вернул неожиданный ответ%s.', $provider, $url === '' ? '' : ' на ' . $url),
        );
    }

    public static function transport(string $provider, string $reason): self
    {
        return new self(sprintf('Не удалось обратиться к API мессенджера %s: %s', $provider, $reason));
    }
}