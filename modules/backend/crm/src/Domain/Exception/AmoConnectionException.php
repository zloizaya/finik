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

namespace App\Module\Crm\Domain\Exception;

use RuntimeException;

/**
 * Ошибка подключения к amoCRM: неверный токен/субдомен или API недоступен.
 *
 * Сообщение безопасно показывать администратору: токен в него не попадает.
 */
final class AmoConnectionException extends RuntimeException
{
    public static function invalidSubdomain(string $subdomain): self
    {
        return new self(sprintf('Некорректный субдомен amoCRM: «%s».', $subdomain));
    }

    public static function invalidToken(): self
    {
        return new self('amoCRM отклонил токен (401). Проверьте долгоживущий токен и субдомен.');
    }

    public static function apiError(int $code, string $description): self
    {
        $suffix = $description === '' ? '' : ': ' . $description;

        return new self(sprintf('amoCRM API вернул ошибку %d%s', $code, $suffix));
    }

    public static function unavailable(): self
    {
        return new self('Не удалось подключиться к amoCRM. Проверьте сеть и субдомен.');
    }

    public static function notConfigured(): self
    {
        return new self('amoCRM ещё не подключён.');
    }

    public static function oauthRequiresConnection(): self
    {
        return new self(
            'Сначала подключите amoCRM по субдомену и долгоживущему токену, '
            . 'затем сохраните OAuth client ID и client secret.',
        );
    }

    public static function invalidOAuthClientId(): self
    {
        return new self('OAuth client ID amoCRM не должен быть пустым.');
    }

    public static function oauthClientSecretRequired(): self
    {
        return new self('Укажите OAuth client secret amoCRM.');
    }

    public static function invalidOAuthClientSecret(): self
    {
        return new self('OAuth client secret amoCRM слишком длинный.');
    }
}
