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
 * Настройка бота имеет недопустимое значение
 * (направление не `expense`/`income`, счёт не в списке чатов и т.п.).
 */
#[UserException]
final class BotInvalidSettingException extends RuntimeException
{
    public static function forDirection(string $direction): self
    {
        return new self(sprintf('Направление операции «%s» недопустимо: ожидается expense или income.', $direction));
    }

    public static function forWalletId(int $walletId): self
    {
        return new self(sprintf('Кошелёк %d не найден.', $walletId));
    }
}