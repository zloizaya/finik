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
 * Токен Модульбанка отсутствует или отклонён API (HTTP 401).
 *
 * Мапится в HTTP 422, а не 401:401 у фронтенда означает «сессия истекла»
 * и разлогинивает пользователя, а токен банка к сессии Finik отношения не имеет.
 */
#[UserException]
final class ModulbankInvalidCredentialsException extends BankProviderSystemException
{
    public static function forMissingToken(): self
    {
        return new self('Токен Модульбанка не задан: укажите токен из Личного кабинета.');
    }

    public static function forRejected(): self
    {
        return new self('API Модульбанка отклонил токен: проверьте токен в Личном кабинете Модульбанка.');
    }
}
