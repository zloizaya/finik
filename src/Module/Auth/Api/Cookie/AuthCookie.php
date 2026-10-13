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

namespace App\Module\Auth\Api\Cookie;

use Psr\Http\Message\ServerRequestInterface;

use function explode;
use function strlen;
use function sprintf;
use function str_starts_with;
use function substr;
use function trim;

/**
 * HttpOnly-cookie с API-токеном (REPORT #19: токен больше не живёт в localStorage).
 *
 * Браузер шлёт cookie автоматически на same-origin запросы фронта
 * (прокси `/finik-api/*`), поэтому JS токен не видит и не хранит.
 * Заголовок `Authorization: Bearer` продолжает работать для API-клиентов
 * (Postman, Codeception-тесты) — cookie альтернатива, а не замена.
 *
 * Атрибуты: HttpOnly (нет доступа из JS), SameSite=Strict (браузер не шлёт
 * cookie на кросс-сайтовых запросах — основная CSRF-защита), Path=/;
 * Secure — только в prod (dev-стенд работает по http://localhost).
 */
final readonly class AuthCookie
{
    public const NAME = 'finik_auth_token';

    public static function forToken(string $token, int $ttlDays, bool $secure): string
    {
        // ttlDays = 0 (API_TOKEN_TTL_DAYS=0) — бессрочный токен: cookie без
        // Max-Age, живёт до закрытия браузера (session cookie). Max-Age=0
        // означал бы удаление cookie, поэтому он здесь не ставится.
        $cookie = sprintf('%s=%s; Path=/', self::NAME, $token);
        if ($ttlDays > 0) {
            $cookie .= sprintf('; Max-Age=%d', $ttlDays * 86400);
        }

        $cookie .= '; HttpOnly; SameSite=Strict';

        return $secure ? $cookie . '; Secure' : $cookie;
    }

    public static function clear(bool $secure): string
    {
        $cookie = sprintf('%s=; Path=/; Max-Age=0; HttpOnly; SameSite=Strict', self::NAME);

        return $secure ? $cookie . '; Secure' : $cookie;
    }

    /** Токен из cookie-заголовка запроса; null, если cookie нет. */
    public static function fromRequest(ServerRequestInterface $request): ?string
    {
        $header = $request->getHeaderLine('Cookie');
        if ($header === '') {
            return null;
        }

        foreach (explode(';', $header) as $pair) {
            $pair = trim($pair);
            if (!str_starts_with($pair, self::NAME . '=')) {
                continue;
            }

            $value = substr($pair, strlen(self::NAME) + 1);

            return $value !== '' ? $value : null;
        }

        return null;
    }
}
