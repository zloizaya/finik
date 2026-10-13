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

namespace App\Module\Bank\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Счёт подключения не найден среди счетов Модульбанка.
 *
 * Возникает, когда в `account-info` нет счёта с номером подключения, либо API
 * отвечает 400 `{exceptionType: 'AccessDenied'}` («у пользователя нет доступа
 * к счёту») — оба случая означают «счёт не относится к токену» → HTTP 404.
 */
#[UserException]
final class ModulbankAccountNotFoundException extends BankProviderSystemException
{
    public static function forNumber(string $number): self
    {
        return new self('Счёт ' . $number . ' не найден среди счетов Модульбанка этого токена.');
    }

    public static function forAccessDenied(): self
    {
        return new self('У пользователя нет доступа к счёту в Модульбанке.');
    }
}
