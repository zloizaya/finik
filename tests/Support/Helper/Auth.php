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

namespace App\Tests\Support\Helper;

use Codeception\Module;
use Codeception\TestInterface;

use function json_decode;

final class Auth extends Module
{
    private const EMAIL = 'admin@finik.local';
    private const PASSWORD = 'secret123';
    private const TOKEN_URL = '/auth/tokens';

    /** @var string|null */
    private ?string $token = null;

    /**
     * Очистить cookie-jar браузера.
     *
     * Логин ставит httpOnly-cookie (REPORT #19), а Guzzle-джар хранит её между
     * запросами внутри теста: без очистки `deleteHeader('Authorization')` не
     * деаутентифицирует — запрос проходит по cookie. Нужна тестам на 401.
     */
    public function clearCookies(): void
    {
        $this->getModule('PhpBrowser')->client->getCookieJar()->clear();
    }

    public function _before(TestInterface $test): void
    {
        $rest = $this->getModule('REST');
        $rest->haveHttpHeader('Content-Type', 'application/json');
        $rest->sendPost(self::TOKEN_URL, [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

        $response = json_decode($rest->grabResponse(), true);
        $this->token = $response['data']['token'] ?? null;

        if ($this->token === null) {
            throw new \RuntimeException('Unable to obtain auth token for API tests.');
        }

        $rest->amBearerAuthenticated($this->token);

        // Login ставит httpOnly-cookie (REPORT #19), а BrowserKit-джар
        // (PhpBrowser) хранит её между запросами внутри теста. Большинство
        // тестов проверяют семантику «только Bearer» (deleteHeader
        // ('Authorization') → 401) — вычищаем джар, чтобы cookie молча не
        // аутентифицировала такие запросы. Cookie-сценарии (AuthCest) ставят
        // cookie сами явно. clear(), а не resetCookie(name): у stored-cookie
        // домен = хост URI (127.0.0.1), а resetCookie по умолчанию сравнивает
        // домен с '' и не удаляет её.
        $phpBrowser = $this->getModule('PhpBrowser');
        /** @var \Symfony\Component\BrowserKit\AbstractBrowser $client */
        $client = $phpBrowser->client;
        $client->getCookieJar()->clear();
    }
}