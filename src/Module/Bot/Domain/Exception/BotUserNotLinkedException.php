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
 * От пользователя мессенджера: привязка аккаунта не найдена или истекла.
 *
 * Бот ловит это исключение и отвечает подсказкой «Привяжите аккаунт»
 * (без раскрытия деталей и без HTTP-ошибки — webhook всегда 200).
 */
#[UserException]
final class BotUserNotLinkedException extends RuntimeException
{
    public static function forUpdate(): self
    {
        return new self('Аккаунт не привязан.');
    }

    public static function forCode(string $code): self
    {
        return new self(sprintf('Код привязки «%s» не найден или истёк.', $code));
    }
}