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

namespace App\Module\Auth\Api\Middleware;

use App\Module\Auth\Api\Cookie\AuthCookie;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function str_starts_with;
use function substr;

/**
 * Извлекает API-токен и кладёт userId в атрибут запроса.
 *
 * Источники токена (в порядке приоритета):
 * 1. заголовок `Authorization: Bearer <token>` — API-клиенты (Postman, тесты);
 * 2. httpOnly-cookie `finik_auth_token` (REPORT #19) — фронтенд: браузер шлёт
 *    её автоматически на same-origin запросы, JS к токену не имеет доступа.
 */
final readonly class AuthenticationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private AuthServiceInterface $authService,
        private CurrentUserIdHolder $currentUserIdHolder,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->currentUserIdHolder->set(null);

        $token = $this->extractBearerToken($request) ?? AuthCookie::fromRequest($request);

        if ($token === null) {
            return $handler->handle($request);
        }

        $user = $this->authService->authenticate($token);
        if ($user === null) {
            return $handler->handle($request);
        }

        $this->currentUserIdHolder->set($user->getId());

        return $handler->handle($request->withAttribute('userId', (string) $user->getId()));
    }

    private function extractBearerToken(ServerRequestInterface $request): ?string
    {
        $authHeader = $request->getHeaderLine('Authorization');

        if ($authHeader === '' || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }

        $token = substr($authHeader, 7);

        return $token !== '' ? $token : null;
    }
}