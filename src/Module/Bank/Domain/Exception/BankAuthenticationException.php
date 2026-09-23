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
 * Банковская ошибка аутентификации (отсутствуют креды или истёк access_token).
 */
#[UserException]
final class BankAuthenticationException extends \RuntimeException
{
    public static function forMissingCredentials(): self
    {
        return new self('Bank authentication is not configured (missing client credentials).');
    }

    public static function forRefreshFailed(): self
    {
        return new self('Failed to refresh the bank access token.');
    }

    public static function forExpiredToken(): self
    {
        return new self('Bank access token is expired or invalid.');
    }
}